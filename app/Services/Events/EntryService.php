<?php

namespace App\Services\Events;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\LicenceFunction;
use App\Enums\LicenceStatus;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\Licence;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Competition\DrawService;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Engagements (EVT-03 à EVT-06, EVT-08, EVT-12) : le club engage, la fédération valide. */
class EntryService
{
    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private NotificationService $notifications,
    ) {}

    /**
     * Tout est enregistré, ou rien si une personne n'est pas éligible.
     *
     * @param  array<string, mixed>  $input  video_consent et entries : function, athlete_id et event_category_id, ou user_id
     * @return Collection<int, Entry>
     */
    public function enter(User $actor, Event $event, array $input): Collection
    {
        $this->authorize($this->access->eventClubIds($actor) !== []);
        $data = Validator::make($input, [
            'entries' => ['required', 'array', 'max:200'],
            'entries.*.function' => ['required', Rule::enum(LicenceFunction::class)],
            'entries.*.athlete_id' => ['nullable', 'required_if:entries.*.function,athlete', 'string'],
            'entries.*.event_category_id' => ['nullable', 'string'],
            'entries.*.user_id' => ['nullable', 'required_unless:entries.*.function,athlete', 'string'],
            'video_consent' => ['required', 'accepted'],
        ], [
            'entries.required' => __('Choisissez au moins une personne.'),
            'entries.*.athlete_id.required_if' => __('Choisissez un athlète.'),
            'entries.*.user_id.required_unless' => __('Choisissez un coach ou un arbitre.'),
            'video_consent.*' => __('La clause de captation vidéo doit être acceptée.'),
        ])->validate();

        return DB::transaction(function () use ($actor, $event, $data) {
            $event = Event::lockForUpdate()->findOrFail($event->id);
            $this->assertOpen($event);
            $entries = new Collection;
            $problems = [];

            foreach ($data['entries'] as $row) {
                $function = LicenceFunction::from($row['function']);
                $problem = match (true) {
                    $function !== LicenceFunction::Athlete => $this->prepareStaff($actor, $event, $function, $row['user_id'], $entries),
                    $event->type === EventType::DanExam => __('Un candidat s\'inscrit avec son dossier, depuis la page « Passages de DAN ».'),
                    default => $this->prepareAthlete($actor, $event, $row, $entries),
                };

                if ($problem) {
                    $problems[] = $problem;
                }
            }

            if (Club::whereKey($entries->pluck('club_id')->unique())->where('active', false)->exists()) {
                $problems[] = __('Ce club est désactivé.');
            }

            if ($problems) {
                throw ValidationException::withMessages(['entries' => $problems]);
            }

            return $this->register($actor, $event, $entries);
        });
    }

    /** Appelé par CandidateService, qui contrôle le DAN visé et le dossier (ACA-05). */
    public function enterCandidate(User $actor, Event $event, Athlete $athlete): Entry
    {
        $this->authorize($this->access->canApplyToExam($actor, $athlete->club_id, $athlete->user_id));

        return DB::transaction(function () use ($actor, $event, $athlete) {
            $event = Event::with('minGrade')->lockForUpdate()->findOrFail($event->id);
            $this->assertOpen($event);
            $entry = $this->entryFor($event, ['athlete_id' => $athlete->id], new Collection);
            $problem = match (true) {
                $entry === null => __('déjà inscrit'),
                ! $athlete->club->active => __('son club est désactivé'),
                default => $this->candidateProblem($event, $athlete),
            };

            if ($problem) {
                throw ValidationException::withMessages(['athlete_id' => "{$athlete->full_name} : $problem"]);
            }

            $entry->forceFill(['club_id' => $athlete->club_id, 'function' => LicenceFunction::Athlete])->setRelation('athlete', $athlete);

            return $this->register($actor, $event, new Collection([$entry]))->first();
        });
    }

    /** Licence et grade minimum de l'événement. */
    public function candidateProblem(Event $event, Athlete $athlete): ?string
    {
        return $this->athleteProblem($event, $athlete, $this->validLicences($event)->where('athlete_id', $athlete->id)->exists(), true);
    }

    /** @param Collection<int, Entry> $entries @return Collection<int, Entry> */
    private function register(User $actor, Event $event, Collection $entries): Collection
    {
        foreach ($entries as $entry) {
            // Des frais déjà payés restent acquis si la personne avait été retirée.
            $fee = $entry->paid_at ? $entry->fee_amount : ($event->type->charges($entry->function) ? $event->entry_fee : null);
            $entry->forceFill([
                'status' => $fee === null || $entry->paid_at ? EntryStatus::Pending : EntryStatus::Unpaid, 'fee_amount' => $fee, 'video_consented_at' => now(), 'withdrawal_reason' => null, 'decided_at' => null,
            ])->save();
            $this->audit->record('engagement.demande', $actor, $entry);
        }

        // Un engagement à payer n'arrive à la fédération qu'après le paiement.
        if ($count = $entries->where('status', EntryStatus::Pending)->count()) {
            $this->notifications->toFederation($this->alert($event, $count > 1 ? Phrase::of(':count engagements à valider', ['count' => $count]) : Phrase::of('Engagement à valider'), $event->title));
        }

        return $entries;
    }

    /** Le club retire son engagement jusqu'à la date limite, puis c'est bloqué (EVT-05). */
    public function withdraw(User $actor, Entry $entry): void
    {
        $this->authorize($this->access->canManageEntries($actor, $entry->club_id));
        $this->remove($actor, $entry);
    }

    /** L'athlète peut aussi retirer sa propre candidature. */
    public function withdrawCandidate(User $actor, Entry $entry): void
    {
        $this->authorize($entry->athlete !== null && $this->access->canApplyToExam($actor, $entry->club_id, $entry->athlete->user_id));
        $this->remove($actor, $entry);
    }

    private function remove(User $actor, Entry $entry): void
    {
        DB::transaction(function () use ($actor, $entry) {
            $this->assertOpen(Event::lockForUpdate()->findOrFail($entry->event_id));
            $entry = $this->lock($entry, EntryStatus::Unpaid, EntryStatus::Pending, EntryStatus::Validated);
            $this->assertNotDrawn($entry);
            $entry->forceFill(['status' => EntryStatus::Withdrawn])->save();
            $this->audit->record('engagement.retrait', $actor, $entry);
        });
    }

    /**
     * L'éligibilité est contrôlée de nouveau : une licence ou une fiche a pu changer depuis la demande.
     *
     * @param  list<string>  $ids
     * @return int le nombre d'engagements validés
     */
    public function approve(User $actor, Event $event, array $ids): int
    {
        $this->authorizeDecision($actor, $event, $ids);

        return DB::transaction(function () use ($actor, $event, $ids) {
            $event = Event::lockForUpdate()->findOrFail($event->id);
            $this->assertRunning($event);
            $entries = $event->entries()->with(['athlete.grade', 'user', 'category', 'candidate.examGrade.items', 'candidate.documents'])->whereKey($ids)
                ->where('status', EntryStatus::Pending)->lockForUpdate()->get();

            if ($entries->isEmpty()) {
                throw ValidationException::withMessages(['entries' => __('Choisissez au moins un engagement à valider.')]);
            }

            $problems = $entries->map(fn (Entry $entry): ?string => ($problem = $this->problem($event, $entry) ?? $this->dossierProblem($entry)) ? "{$entry->person_name} : $problem" : null)->filter()->values()->all();

            if ($problems) {
                throw ValidationException::withMessages(['entries' => $problems]);
            }

            foreach ($entries as $entry) {
                $entry->forceFill(['status' => EntryStatus::Validated, 'decided_at' => now()])->save();
                $this->audit->record('engagement.validation', $actor, $entry);
                $this->tellCandidate($entry, Phrase::of('Dossier validé'), $event->title);
            }

            foreach ($entries->groupBy('club_id') as $clubId => $group) {
                $this->notifications->toClub((string) $clubId, $this->alert(
                    $event, $group->count() > 1 ? Phrase::of(':count engagements validés', ['count' => $group->count()]) : Phrase::of('Engagement validé'), $event->title,
                ));
            }

            return $entries->count();
        });
    }

    public function refuse(User $actor, Entry $entry, ?string $reason): void
    {
        $this->authorizeDecision($actor, $entry->event, [$entry->id]);
        $reason = Str::squish((string) $reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate();

        DB::transaction(function () use ($actor, $entry, $reason) {
            $event = Event::lockForUpdate()->findOrFail($entry->event_id);
            $this->assertRunning($event);
            $entry = $this->lock($entry, EntryStatus::Pending, EntryStatus::Validated);
            $this->assertNotDrawn($entry);
            $entry->forceFill(['status' => EntryStatus::Withdrawn, 'withdrawal_reason' => $reason, 'decided_at' => now()])->save();
            $this->audit->record('engagement.refus', $actor, $entry);
            $this->notifications->toClub($entry->club_id, $this->alert($event, Phrase::of('Engagement refusé'), "{$entry->person_name} · {$reason}"));
            $this->tellCandidate($entry, Phrase::of('Dossier refusé'), "{$event->title} · {$reason}");
        });
    }

    /** La liste publique suit ensuite les validations (EVT-08). */
    public function publishList(User $actor, Event $event): void
    {
        $this->authorize($this->access->canManageEvents($actor));

        DB::transaction(function () use ($actor, $event) {
            $event = Event::lockForUpdate()->findOrFail($event->id);
            $this->assertRunning($event);

            if ($event->entries_published_at) {
                return;
            }

            if (! $event->entries()->where(['status' => EntryStatus::Validated, 'function' => LicenceFunction::Athlete])->exists()) {
                throw ValidationException::withMessages(['entries' => __('Validez d\'abord au moins un athlète.')]);
            }

            $event->forceFill(['entries_published_at' => now()])->save();
            $this->audit->record('evenement.liste_publiee', $actor, $event);
        });
    }

    /** Tous pour la fédération, ceux de son club pour un responsable. @return Builder<Entry> */
    public function visibleTo(User $actor): Builder
    {
        $clubIds = $this->access->eventClubIds($actor);

        return Entry::query()->when($clubIds !== null, fn ($query) => $query->whereIn('club_id', $clubIds));
    }

    /** La liste publiée par la fédération, vide avant. @return Collection<int, Entry> */
    public function published(Event $event): Collection
    {
        return $event->entries_published_at
            ? $event->entries()->with(['athlete', 'club', 'category'])->where(['status' => EntryStatus::Validated, 'function' => LicenceFunction::Athlete])->get()
            : new Collection;
    }

    /**
     * Athlètes du club, avec leurs catégories possibles ou la raison qui les bloque (EVT-06).
     *
     * @return \Illuminate\Support\Collection<int, array{athlete: Athlete, categories: Collection<int, EventCategory>, problem: ?string, entry: ?Entry}>
     */
    public function athleteCandidates(User $actor, Event $event, string $clubId): \Illuminate\Support\Collection
    {
        $this->authorize($this->access->canManageEntries($actor, $clubId));
        $event->loadMissing(['categories', 'minGrade']);
        $licensed = $this->validLicences($event)->where('club_id', $clubId)->whereNotNull('athlete_id')->pluck('athlete_id')->flip();
        $entries = $event->activeEntries()->where('club_id', $clubId)->get()->keyBy('athlete_id');

        return Athlete::with(['grade', 'weightCategory', 'currentLicence'])->where('club_id', $clubId)->orderBy('last_name')->orderBy('first_name')->get()
            ->map(function (Athlete $athlete) use ($event, $licensed, $entries): array {
                $categories = $event->categories->filter(fn (EventCategory $category) => $category->accepts($athlete, $event))->values();

                return [
                    'athlete' => $athlete, 'categories' => $categories, 'entry' => $entries->get($athlete->id),
                    'problem' => $this->athleteProblem($event, $athlete, $licensed->has($athlete->id), $event->type !== EventType::Competition || $categories->isNotEmpty()),
                ];
            });
    }

    /** Licences valides des coachs et arbitres du club, sans ceux déjà engagés. @return Collection<int, Licence> */
    public function staffCandidates(User $actor, Event $event, string $clubId): Collection
    {
        $this->authorize($this->access->canManageEntries($actor, $clubId));
        $entered = $event->activeEntries()->whereNotNull('user_id')->get();

        return $this->validLicences($event)->with('user')->where('club_id', $clubId)->whereNotNull('user_id')->get()
            ->reject(fn (Licence $licence): bool => $entered->contains(fn (Entry $entry) => $entry->user_id === $licence->user_id && $entry->function === $licence->function))
            ->values();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, Entry>  $entries
     */
    private function prepareAthlete(User $actor, Event $event, array $row, Collection $entries): ?string
    {
        $athlete = Athlete::with('grade')->find($row['athlete_id']);
        $this->authorize($athlete !== null && $this->access->canManageEntries($actor, $athlete->club_id));

        if (! $event->type->acceptsAthletes()) {
            return __(':full_name : cet événement ne reçoit que des coachs et des arbitres.', ['full_name' => $athlete->full_name]);
        }

        $entry = $this->entryFor($event, ['athlete_id' => $athlete->id], $entries);

        if (! $entry) {
            return __(':full_name : déjà engagé.', ['full_name' => $athlete->full_name]);
        }

        $category = $event->type === EventType::Competition ? $event->categories()->find($row['event_category_id'] ?? null) : null;

        if (! $category && $event->type === EventType::Competition) {
            return __(':full_name : choisissez une catégorie.', ['full_name' => $athlete->full_name]);
        }

        $entry->forceFill(['club_id' => $athlete->club_id, 'function' => LicenceFunction::Athlete]);
        $entry->category()->associate($category);
        $entry->enteredCategory()->associate($category);
        $entry->setRelation('athlete', $athlete);
        $entries->push($entry);

        return ($problem = $this->problem($event, $entry)) ? "{$athlete->full_name} : $problem" : null;
    }

    /** @param Collection<int, Entry> $entries */
    private function prepareStaff(User $actor, Event $event, LicenceFunction $function, string $userId, Collection $entries): ?string
    {
        $clubIds = $this->access->eventClubIds($actor);
        $licence = $this->validLicences($event)->with('user')->where(['user_id' => $userId, 'function' => $function])
            ->when($clubIds !== null, fn ($query) => $query->whereIn('club_id', $clubIds))->first();

        // La même réponse pour un inconnu et pour une personne d'un autre club.
        if (! $licence) {
            return __('Aucune licence :function valide dans ce club pour cette personne.', ['function' => $function->label()]);
        }

        $entry = $this->entryFor($event, ['user_id' => $userId, 'function' => $function], $entries);

        if (! $entry) {
            return __(':full_name : déjà engagé.', ['full_name' => $licence->user->full_name]);
        }

        $entry->forceFill(['club_id' => $licence->club_id, 'event_category_id' => null]);
        $entry->setRelation('user', $licence->user);
        $entries->push($entry);

        return null;
    }

    /**
     * Un engagement retiré reprend sa ligne ; null si la personne est déjà engagée.
     *
     * @param  array<string, mixed>  $person
     * @param  Collection<int, Entry>  $prepared
     */
    private function entryFor(Event $event, array $person, Collection $prepared): ?Entry
    {
        $entry = $event->entries()->where($person)->first() ?? (new Entry)->forceFill(['event_id' => $event->id, ...$person]);
        $repeated = $prepared->contains(fn (Entry $other): bool => $other->only(array_keys($person)) === $entry->only(array_keys($person)));

        return $repeated || ($entry->exists && $entry->status !== EntryStatus::Withdrawn) ? null : $entry;
    }

    /** Ce qui rend un engagement impossible, ou null (EVT-06). */
    private function problem(Event $event, Entry $entry): ?string
    {
        $person = $entry->athlete_id ? ['athlete_id' => $entry->athlete_id] : ['user_id' => $entry->user_id, 'function' => $entry->function];
        $licensed = $this->validLicences($event)->where($person)->exists();

        return $entry->athlete
            ? $this->athleteProblem($event, $entry->athlete, $licensed, $event->type !== EventType::Competition || $entry->category?->accepts($entry->athlete, $event))
            : ($licensed ? null : __('pas de licence valide le jour de l\'événement'));
    }

    /** Un candidat n'est validé qu'avec toutes ses pièces (ACA-05). */
    private function dossierProblem(Entry $entry): ?string
    {
        if ($entry->candidate?->examGrade->published_at !== null) {
            return __('la liste des admis est déjà publiée');
        }

        $missing = $entry->candidate?->missing();

        return $missing?->isNotEmpty() ? __('dossier incomplet, il manque : :documents', ['documents' => $missing->pluck('name')->implode(', ')]) : null;
    }

    private function athleteProblem(Event $event, Athlete $athlete, bool $licensed, bool $categoryFits): ?string
    {
        return match (true) {
            ! $licensed => __('pas de licence valide le jour de l\'événement'),
            $event->minGrade && $athlete->grade->position < $event->minGrade->position => __('grade minimum : :min_grade', ['min_grade' => $event->minGrade->name]),
            ! $categoryFits => __('aucune catégorie ouverte pour son âge et son sexe, ou catégorie incompatible'),
            default => null,
        };
    }

    /** Licences validées dont la saison couvre tout l'événement. @return Builder<Licence> */
    private function validLicences(Event $event): Builder
    {
        return Licence::query()->where('status', LicenceStatus::Validated)->whereHas('season', fn ($query) => $query
            ->whereDate('starts_on', '<=', $event->starts_on)->whereDate('ends_on', '>=', $event->ends_on));
    }

    private function lock(Entry $entry, EntryStatus ...$from): Entry
    {
        $entry = Entry::lockForUpdate()->findOrFail($entry->id);

        if (! in_array($entry->status, $from, true)) {
            throw ValidationException::withMessages(['entries' => __('Cet engagement est « :status » : l\'action n\'est plus possible.', ['status' => $entry->status->label()])]);
        }

        return $entry;
    }

    /** Seul un athlète validé peut figurer dans un tirage, ou avoir des résultats à un passage de DAN. */
    private function assertNotDrawn(Entry $entry): void
    {
        if ($entry->status === EntryStatus::Validated) {
            DrawService::assertNotPublished([$entry->event_category_id], 'entries');

            if ($entry->candidate?->results()->exists()) {
                throw ValidationException::withMessages(['entries' => __('Ce candidat a déjà des résultats : son dossier ne change plus.')]);
            }
        }
    }

    private function assertOpen(Event $event): void
    {
        if (! $event->acceptsEntries()) {
            throw ValidationException::withMessages(['entries' => __('Les engagements de cet événement sont fermés.')]);
        }
    }

    private function assertRunning(Event $event): void
    {
        if ($event->status !== EventStatus::Published || $event->isOver()) {
            throw ValidationException::withMessages(['entries' => __('L\'événement n\'est pas publié, ou il est annulé ou terminé.')]);
        }
    }

    private function alert(Event $event, string|Phrase $title, string|Phrase $body): InAppNotification
    {
        return new InAppNotification($title, $body, 'calendar', route('events.show', $event, absolute: false));
    }

    /** La fédération, ou le staff technique pour les seuls candidats d'un passage de DAN (ACA-07). @param list<string> $ids */
    private function authorizeDecision(User $actor, Event $event, array $ids): void
    {
        $this->authorize($this->access->canManageEvents($actor)
            || ($this->access->canManageExams($actor) && $event->entries()->whereKey($ids)->whereDoesntHave('candidate')->doesntExist()));
    }

    /** Un candidat a pu s'inscrire seul : il est prévenu en plus de son club. */
    private function tellCandidate(Entry $entry, Phrase $title, string $body): void
    {
        if ($entry->candidate !== null) {
            $entry->athlete->user?->notify(new InAppNotification($title, $body, 'medal', route('dan.candidate', $entry->candidate, absolute: false)));
        }
    }

    private function authorize(bool $allowed): void
    {
        throw_unless($allowed, AuthorizationException::class, __('Vous n\'avez pas le droit de faire cette action sur cet engagement.'));
    }
}
