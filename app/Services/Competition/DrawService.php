<?php

namespace App\Services\Competition;

use App\Enums\ContestState;
use App\Enums\DrawFormat;
use App\Enums\DrawStatus;
use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\LicenceFunction;
use App\Models\Club;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\Region;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Tirages (CMP-01 à CMP-04) : la fédération règle, tire, contrôle puis publie. */
class DrawService
{
    /** Valeurs du cahier de conception, chapitre 08. previous : édition dont viennent les têtes de série, null pour la dernière du même nom. */
    public const DEFAULTS = ['pool_max' => 5, 'groups_max' => null, 'seeds' => 8, 'separate_clubs' => true, 'separate_regions' => false, 'previous' => null];

    /** Une poule imposée reste jouable en une journée. */
    private const POOL_LIMIT = 10;

    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private DrawEngine $engine,
        private NotificationService $notifications,
    ) {}

    /** Critères de la compétition (CMP-01). Un tirage déjà fait garde les siens. @param array<string, mixed> $input */
    public function configure(User $actor, Event $event, array $input): Event
    {
        $this->authorize($actor);
        $data = Validator::make($input, [
            'pool_max' => ['bail', 'required', 'integer', 'between:2,'.self::POOL_LIMIT],
            'groups_max' => ['bail', 'nullable', 'integer', 'gt:pool_max', 'min:'.DrawFormat::Groups->minimum(), 'max:64'],
            'seeds' => ['required', Rule::in([0, 4, 8])],
            'previous' => ['nullable', 'string', Rule::in([SeedingService::MANUAL, ...$this->seeding()->candidates($event)->pluck('id')])],
            'separate_clubs' => ['required', 'boolean'],
            'separate_regions' => ['required', 'boolean'],
        ], ['groups_max.gt' => __('Ce nombre doit dépasser celui de la poule unique.')])->validate();

        return DB::transaction(function () use ($actor, $event, $data) {
            $event = $this->lock($event);
            $settings = [
                'pool_max' => (int) $data['pool_max'], 'groups_max' => ($data['groups_max'] ?? null) === null ? null : (int) $data['groups_max'], 'seeds' => (int) $data['seeds'],
                'separate_clubs' => filter_var($data['separate_clubs'], FILTER_VALIDATE_BOOLEAN), 'separate_regions' => filter_var($data['separate_regions'], FILTER_VALIDATE_BOOLEAN),
                'previous' => $data['previous'] ?? null,
            ];

            // MySQL ne garde pas l'ordre des clés : on compare sans lui.
            if ($settings != $this->settings($event)) {
                $event->forceFill(['draw_settings' => $settings])->save();
                $this->audit->record('tirage.criteres', $actor, $event, $settings);
            }

            return $event;
        });
    }

    /** @return array{pool_max: int, groups_max: ?int, seeds: int, separate_clubs: bool, separate_regions: bool} */
    public function settings(Event $event): array
    {
        return [...self::DEFAULTS, ...($event->draw_settings ?? [])];
    }

    /**
     * Tire une catégorie. Un brouillon se relance avec une nouvelle graine ; chaque essai reste dans le journal.
     *
     * @param  array<string, mixed>  $input  format imposé, et seeds : engagements dans l'ordre ; sans seeds, les places de l'édition précédente
     */
    public function generate(User $actor, Event $event, string $categoryId, array $input = []): Draw
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $event, $categoryId, $input) {
            $event = $this->lock($event);
            $category = $event->categories()->find($categoryId) ?? throw ValidationException::withMessages(['draw' => __('Choisissez une catégorie de cette compétition.')]);
            $current = $this->current($category);

            if ($current?->status === DrawStatus::Published) {
                throw ValidationException::withMessages(['draw' => __('Ce tirage est publié. Retirez-le avec un motif avant de le refaire.')]);
            }

            $entries = $this->eligible($event)->where('event_category_id', $category->id)->with('club')->orderBy('id')->get();
            $input['seeds'] ??= array_keys($this->seeding()->places($event, $category));
            $settings = ['version' => DrawEngine::VERSION, 'format' => null, ...$this->settings($event)];
            [$settings['format'], $seeds] = $this->options($input, $entries->modelKeys(), $settings['seeds']);
            $entrants = $entries->toBase()->map(fn (Entry $entry): array => [
                'entry_id' => $entry->id, 'club_id' => $entry->club_id, 'region_id' => $entry->club->region_id, 'seed' => $seeds[$entry->id] ?? null,
            ])->all();
            $seed = bin2hex(random_bytes(16));
            $result = $this->engine->run($entrants, $settings, $seed);

            $current?->delete();
            $draw = (new Draw)->forceFill([
                'event_id' => $event->id, 'event_category_id' => $category->id, 'format' => $result['format'], 'status' => DrawStatus::Draft, 'seed' => $seed,
                'settings' => $settings, 'entrants' => $entrants, 'warnings' => $this->warnings($result['clashes']), 'drawn_by_id' => $actor->id,
            ]);
            $draw->save();

            foreach ($result['contests'] as $row) {
                $contest = (new Contest)->forceFill([
                    'draw_id' => $draw->id, 'number' => $row['number'], 'phase' => $row['phase'], 'pool' => $row['pool'], 'round' => $row['round'], 'position' => $row['position'],
                    'white_entry_id' => $row['white'], 'blue_entry_id' => $row['blue'], 'white_from' => $row['white_from'], 'blue_from' => $row['blue_from'],
                    'state' => $row['bye'] ? ContestState::Bye : ContestState::Pending, 'winner_entry_id' => $row['bye'] ? $row['white'] : null,
                ]);
                $contest->save();
            }

            $this->audit->record('tirage.generation', $actor, $draw, ['categorie' => Phrase::french(fn (): string => $category->label), 'engages' => count($entrants), 'graine' => $seed]);

            return $draw;
        });
    }

    /** Tire toutes les catégories qui ont des athlètes pesés et pas encore de tirage. @return int le nombre de tirages */
    public function generateMissing(User $actor, Event $event): int
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $event) {
            $event = $this->lock($event);
            $missing = $this->eligible($event)->distinct()->pluck('event_category_id')
                ->diff(Draw::current()->where('event_id', $event->id)->pluck('event_category_id'));

            if ($missing->isEmpty()) {
                throw ValidationException::withMessages(['draw' => __('Aucune catégorie avec des athlètes pesés n\'attend un tirage.')]);
            }

            $missing->each(fn (string $categoryId) => $this->generate($actor, $event, $categoryId));

            return $missing->count();
        });
    }

    /** Le tableau est figé, avec son empreinte. */
    public function publish(User $actor, Draw $draw): Draw
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $draw) {
            $event = $this->lock($draw->event);
            $draw = Draw::with(['category', 'contests'])->lockForUpdate()->find($draw->id);

            if ($draw?->status !== DrawStatus::Draft) {
                throw ValidationException::withMessages(['draw' => __('Seul le dernier brouillon se publie. Rechargez la page.')]);
            }

            if ($this->isOutdated($draw)) {
                throw ValidationException::withMessages(['draw' => __('La liste des athlètes pesés a changé depuis ce tirage : relancez-le.')]);
            }

            $draw->forceFill(['status' => DrawStatus::Published, 'published_by_id' => $actor->id, 'published_at' => now(), 'fingerprint' => $this->fingerprint($draw)])->save();
            $event->forceFill(['contests_planned_at' => null])->save();
            $this->audit->record('tirage.publication', $actor, $draw, ['categorie' => Phrase::french(fn (): string => $draw->category->label), 'graine' => $draw->seed, 'empreinte' => $draw->fingerprint]);
            $this->notify($event, $draw, Phrase::of('Tirage publié'), $draw->category->phrase(' · '.$event->title));

            return $draw;
        });
    }

    /** Seule façon de changer un tirage publié : il reste en base, avec le motif et son auteur (NF-09). */
    public function withdraw(User $actor, Draw $draw, ?string $reason): void
    {
        $this->authorize($actor);
        $reason = Str::squish((string) $reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate();

        DB::transaction(function () use ($actor, $draw, $reason) {
            $event = $this->lock($draw->event);
            $draw = Draw::with('category')->lockForUpdate()->find($draw->id);

            if ($draw?->status !== DrawStatus::Published) {
                throw ValidationException::withMessages(['reason' => __('Ce tirage n\'est pas publié.')]);
            }

            if ($draw->contests()->whereNotNull('called_at')->exists()) {
                throw ValidationException::withMessages(['reason' => __('Des combats de cette catégorie sont déjà appelés : son tirage ne se retire plus.')]);
            }

            $draw->forceFill(['status' => DrawStatus::Withdrawn, 'withdrawn_by_id' => $actor->id, 'withdrawn_at' => now(), 'withdrawal_reason' => $reason])->save();
            $event->forceFill(['contests_planned_at' => null])->save();
            $this->audit->record('tirage.retrait', $actor, $draw, ['categorie' => Phrase::french(fn (): string => $draw->category->label), 'motif' => $reason]);
            $this->notify($event, $draw, Phrase::of('Tirage retiré'), $draw->category->phrase(' · '.$reason));
        });
    }

    /** Refait le calcul et compare : le tableau publié est bien celui de sa graine, et rien n'a été changé en base. */
    public function verify(Draw $draw): bool
    {
        $result = $this->engine->run($draw->entrants, $draw->settings, $draw->seed);
        $drawn = array_map(fn (array $row): array => Collection::make($row)->except('bye')->all(), $result['contests']);

        return $draw->fingerprint !== null && hash_equals($draw->fingerprint, $this->fingerprint($draw))
            && $this->sorted($drawn) === $this->sorted($this->rows($draw));
    }

    /** Engagés validés et pesés (conception, chapitre 08). @return Builder<Entry> */
    public function eligible(Event $event): Builder
    {
        return Entry::where(['event_id' => $event->id, 'function' => LicenceFunction::Athlete, 'status' => EntryStatus::Validated])
            ->whereNotNull('event_category_id')->has('weighIns');
    }

    /** Un athlète a été pesé, déplacé ou retiré depuis ce brouillon. */
    public function isOutdated(Draw $draw): bool
    {
        return $this->eligible($draw->event)->where('event_category_id', $draw->event_category_id)->orderBy('id')->pluck('id')->all()
            !== Collection::make($draw->entrants)->pluck('entry_id')->sort()->values()->all();
    }

    public function current(EventCategory $category): ?Draw
    {
        return Draw::current()->where('event_category_id', $category->id)->latest('id')->first();
    }

    /** Visibles de tous ; ceux d'un événement annulé ne le sont plus. @return Builder<Draw> */
    public function public(Event $event): Builder
    {
        return Draw::published()->where('event_id', $event->id)->whereRelation('event', 'status', EventStatus::Published);
    }

    public static function isOpen(Event $event): bool
    {
        return $event->type === EventType::Competition && $event->status === EventStatus::Published && ! $event->isOver();
    }

    /** Une pesée ou un refus ne change pas en silence un tirage publié. @param list<string|null> $categoryIds */
    public static function assertNotPublished(array $categoryIds, string $field): void
    {
        $draw = Draw::published()->with('category')->whereIn('event_category_id', array_filter($categoryIds))->first();

        if ($draw) {
            throw ValidationException::withMessages([$field => __('Le tirage :category est publié : la fédération doit d\'abord le retirer, avec un motif.', ['category' => $draw->category->label])]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $entryIds
     * @return array{?string, array<string, int>}
     */
    private function options(array $input, array $entryIds, int $maxSeeds): array
    {
        $count = count($entryIds);

        if ($count === 0 || $count > DrawEngine::MAX_ENTRANTS) {
            throw ValidationException::withMessages(['draw' => $count === 0 ? __('Aucun athlète validé et pesé dans cette catégorie.')
                : __('Un tirage reçoit :max_entrants athlètes au plus.', ['max_entrants' => DrawEngine::MAX_ENTRANTS])]);
        }

        $data = Validator::make($input, [
            'format' => ['nullable', Rule::in([DrawFormat::Pool->value, DrawFormat::Groups->value, DrawFormat::Elimination->value])],
            'seeds' => ['nullable', 'array', 'list', "max:$maxSeeds"],
            'seeds.*' => ['string', 'distinct', Rule::in($entryIds)],
        ], [
            'seeds.max' => $maxSeeds ? __('Cette compétition a :max_seeds têtes de série au plus.', ['max_seeds' => $maxSeeds]) : __('Cette compétition n\'a pas de tête de série.'),
            'seeds.*.in' => __('Une tête de série n\'est plus dans cette catégorie, ou n\'est pas pesée.'), 'seeds.*.distinct' => __('Un athlète est deux fois tête de série.'),
        ])->validate();
        $format = DrawFormat::tryFrom($data['format'] ?? '');

        if ($format && ($count < $format->minimum() || ($format === DrawFormat::Pool && $count > self::POOL_LIMIT))) {
            throw ValidationException::withMessages(['format' => $count < $format->minimum() ? __('« :format » demande au moins :minimum athlètes.', ['format' => $format->label(), 'minimum' => $format->minimum()])
                : __('Une poule unique reçoit :pool_limit athlètes au plus.', ['pool_limit' => self::POOL_LIMIT])]);
        }

        return [$format?->value, array_map(fn (int $rank): int => $rank + 1, array_flip($data['seeds'] ?? []))];
    }

    /** Demandé au moment voulu : SeedingService a lui-même besoin de ce service. */
    private function seeding(): SeedingService
    {
        return app(SeedingService::class);
    }

    /** @param list<array{type: string, id: string, count: int, round: ?int}> $clashes @return list<string> */
    private function warnings(array $clashes): array
    {
        $names = ['club' => Club::findMany(array_column($clashes, 'id'))->pluck('name', 'id'), 'region' => Region::findMany(array_column($clashes, 'id'))->pluck('name', 'id')];

        return array_map(function (array $clash) use ($names): string {
            $who = $clash['type'] === 'club' ? $names['club'][$clash['id']] : __('Région :region', ['region' => $names['region'][$clash['id']]]);
            $when = $clash['round'] === null ? __('sont dans la même poule')
                : __('peuvent se rencontrer dès les :lcfirst', ['lcfirst' => Str::lcfirst(Contest::roundName($clash['round']))]);

            return __(':who (:count engagés) : deux athlètes :when.', ['who' => $who, 'count' => $clash['count'], 'when' => $when]);
        }, $clashes);
    }

    private function fingerprint(Draw $draw): string
    {
        $keep = fn (array $values): array => Collection::make($values)->sortKeys()->all();

        return hash('sha256', json_encode([
            'graine' => $draw->seed, 'criteres' => $keep($draw->settings), 'engages' => array_map($keep, $draw->entrants), 'combats' => $this->sorted($this->rows($draw)),
        ], JSON_THROW_ON_ERROR));
    }

    /** Le tableau tel que tiré : un athlète venu d'un autre combat n'y compte pas. @return list<array<string, mixed>> */
    private function rows(Draw $draw): array
    {
        return $draw->contests->toBase()->map(fn (Contest $contest): array => [
            'number' => $contest->number, 'phase' => $contest->phase->value, 'pool' => $contest->pool, 'round' => $contest->round, 'position' => $contest->position,
            'white' => $contest->white_from ? null : $contest->white_entry_id, 'blue' => $contest->blue_from ? null : $contest->blue_entry_id,
            'white_from' => $contest->white_from, 'blue_from' => $contest->blue_from,
        ])->all();
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private function sorted(array $rows): array
    {
        usort($rows, fn (array $a, array $b): int => [$a['phase'], $a['pool'], $a['round'], $a['position']] <=> [$b['phase'], $b['pool'], $b['round'], $b['position']]);

        return $rows;
    }

    private function notify(Event $event, Draw $draw, string|Phrase $title, string|Phrase $body): void
    {
        $url = route('calendar.draws', ['event' => $event, 'categorie' => $draw->event_category_id], absolute: false);

        foreach (array_unique(array_column($draw->entrants, 'club_id')) as $clubId) {
            $this->notifications->toClub($clubId, new InAppNotification($title, $body, 'grid', $url));
        }
    }

    private function lock(Event $event): Event
    {
        $event = Event::lockForUpdate()->findOrFail($event->id);

        if (! self::isOpen($event)) {
            throw ValidationException::withMessages(['draw' => __('Les tirages concernent une compétition publiée, ni annulée ni terminée.')]);
        }

        return $event;
    }

    private function authorize(User $actor): void
    {
        throw_unless($this->access->canManageDraws($actor), AuthorizationException::class, __('Vous n\'avez pas le droit de gérer les tirages.'));
    }
}
