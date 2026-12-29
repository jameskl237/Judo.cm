<?php

namespace App\Services\Events;

use App\Enums\EntryStatus;
use App\Models\Athlete;
use App\Models\Entry;
use App\Models\Event;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use App\Services\Identity\QrCode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Badges avec QR code des athlètes, coachs, arbitres et officiels (EVT-11). */
class AccreditationService
{
    /** Un supplément à payer change la catégorie, pas l'accès à la salle. */
    public const ACCREDITED = [EntryStatus::Validated, EntryStatus::AwaitingPayment];

    private const PRINT_LIMIT = 400;

    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private NotificationService $notifications,
    ) {}

    /** Engagements validés, puis staff et arbitres désignés. @return Collection<int, Badge> */
    public function badges(User $actor, Event $event): Collection
    {
        $this->authorize($actor);
        $designations = $event->designations()->with('user')->get();
        // Un arbitre proposé par son club puis désigné ne porte qu'un badge : celui de la désignation.
        $designated = $designations->map(fn (RoleAssignment $designation): string => $designation->role->value.$designation->user_id)->flip();
        $entries = $event->entries()->with(['athlete', 'user', 'category', 'club.region'])->whereIn('status', self::ACCREDITED)->get()
            ->reject(fn (Entry $entry): bool => $designated->has($entry->function->value.$entry->user_id));

        return $entries->toBase()->map(fn (Entry $entry): Badge => Badge::fromEntry($entry, $event))
            ->concat($designations->map(fn (RoleAssignment $designation): Badge => Badge::fromDesignation($designation, $event)))
            ->sortBy(fn (Badge $badge): string => Str::ascii($badge->person->last_name.' '.$badge->person->first_name), SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Les badges choisis qui sont encore valables.
     *
     * @param  list<string>  $keys
     * @return Collection<int, Badge>
     */
    public function print(User $actor, Event $event, array $keys): Collection
    {
        $badges = $this->badges($actor, $event)->filter(fn (Badge $badge): bool => $badge->problem === null && in_array($badge->key, $keys, true))->values();

        if ($badges->isEmpty() || $badges->count() > self::PRINT_LIMIT) {
            throw ValidationException::withMessages(['badges' => $badges->isEmpty()
                ? __('Choisissez au moins un badge valable d\'un événement publié.') : __('Imprimez :print_limit badges au plus à la fois.', ['print_limit' => self::PRINT_LIMIT])]);
        }

        $this->audit->record('accreditation.impression', $actor, $event, ['badges' => $badges->count()]);

        return $badges;
    }

    /** Demande les photos manquantes : au club pour ses athlètes, à la personne pour un compte. Une fois par jour. */
    public function remind(User $actor, Event $event): int
    {
        $missing = $this->badges($actor, $event)->filter(fn (Badge $badge): bool => $badge->problem === null && ! $badge->hasPhoto());

        if ($missing->isEmpty()) {
            throw ValidationException::withMessages(['badges' => __('Aucune photo ne manque.')]);
        }

        if (! Cache::add("accreditation-reminder:{$event->id}", true, now()->addDay())) {
            throw ValidationException::withMessages(['badges' => __('Une relance est déjà partie depuis moins de 24 heures.')]);
        }

        [$athletes, $accounts] = $missing->partition(fn (Badge $badge): bool => $badge->person instanceof Athlete);
        $clubs = $event->entries()->whereIn('athlete_id', $athletes->pluck('person.id'))->pluck('club_id', 'athlete_id');

        foreach ($athletes->groupBy(fn (Badge $badge): string => $clubs[$badge->person->id]) as $clubId => $group) {
            $names = $group->take(3)->map(fn (Badge $badge): string => $badge->person->full_name)->join(', ').($group->count() > 3 ? '…' : '');
            $this->notifications->toClub((string) $clubId, new InAppNotification(
                $group->count() > 1 ? Phrase::of(':count photos de badge manquantes', ['count' => $group->count()]) : Phrase::of('Photo de badge manquante'), "{$names} · {$event->title}", 'users', route('athletes', absolute: false),
            ));
        }

        Notification::send($accounts->pluck('person')->unique('id'), new InAppNotification(
            Phrase::of('Ajoutez votre photo'), Phrase::of('Elle figurera sur votre badge · :title', ['title' => $event->title]), 'user', route('account', absolute: false),
        ));
        $this->audit->record('accreditation.relance', $actor, $event, ['photos' => $missing->count()]);

        return $missing->count();
    }

    /** Adresse du QR code. La signature couvre le chemin seul : elle ne dépend pas du domaine. */
    public function qrCode(Badge $badge): string
    {
        return QrCode::svg($this->verificationUrl($badge->key));
    }

    public function verificationUrl(string $key): string
    {
        return url(URL::signedRoute('accreditations.verify', ['badge' => $key], absolute: false));
    }

    /** Null si l'adresse a été fabriquée ou modifiée, ou si la désignation n'existe plus. */
    public function verify(Request $request, string $key): ?Badge
    {
        if (! $request->hasValidSignature(absolute: false)) {
            return null;
        }

        $id = Str::after($key, '-');

        if (str_starts_with($key, 'e-')) {
            $entry = Entry::with(['event', 'athlete', 'user', 'category', 'club.region'])->find($id);

            return $entry ? Badge::fromEntry($entry, $entry->event) : null;
        }

        $designation = RoleAssignment::with(['event', 'user'])->where('scope_type', 'event')->whereNotNull('scope_id')->find($id);

        return $designation ? Badge::fromDesignation($designation, $designation->event) : null;
    }

    private function authorize(User $actor): void
    {
        throw_unless($this->access->canManageEvents($actor), AuthorizationException::class, __('Vous n\'avez pas le droit de gérer les accréditations.'));
    }
}
