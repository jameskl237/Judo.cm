<?php

namespace App\Services\Events;

use App\Enums\AccountStatus;
use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\ReminderKind;
use App\Enums\Role;
use App\Enums\ScopeType;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Notifications\AnnouncementNotification;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Rappels avant la date limite et le jour de l'événement (EVT-13).
 * Lancé par le planificateur, jamais par une personne. Le relancer n'envoie rien deux fois.
 */
class ReminderService
{
    /** Premier rappel, en jours avant la date limite. Le second part la veille. */
    private const DAYS_BEFORE = 3;

    public function __construct(private AuditLogger $audit) {}

    /** @return int nombre de rappels envoyés */
    public function sendDue(): int
    {
        $today = Event::today();
        $limit = CarbonImmutable::parse($today)->addDays(self::DAYS_BEFORE)->toDateString();
        $events = Event::where('status', EventStatus::Published)->where(fn ($query) => $query
            ->where(fn ($query) => $query->whereDate('entry_deadline', '>=', $today)->whereDate('entry_deadline', '<=', $limit))
            ->orWhereDate('starts_on', $today))->orderBy('starts_on')->get();
        $sent = 0;

        foreach ($events as $event) {
            foreach ($this->due($event, $today) as $kind) {
                try {
                    $sent += $this->send($event->id, $kind, $today);
                } catch (Throwable $e) {
                    // Un événement en erreur ne prive pas les autres de leurs rappels ; il sera réessayé.
                    report($e);
                }
            }
        }

        return $sent;
    }

    /** Un rappel manqué est rattrapé ; le premier ne part plus si l'heure du second est venue. @return list<ReminderKind> */
    private function due(Event $event, string $today): array
    {
        $daysLeft = $this->daysLeft($event, $today);

        return array_values(array_filter([
            match (true) {
                $daysLeft === null || $daysLeft < 0 || $daysLeft > self::DAYS_BEFORE => null,
                $daysLeft <= 1 => ReminderKind::LastCall,
                default => ReminderKind::Deadline,
            },
            $event->starts_on->toDateString() === $today ? ReminderKind::EventDay : null,
        ]));
    }

    private function daysLeft(Event $event, string $today): ?int
    {
        return $event->entry_deadline === null ? null
            : (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($event->entry_deadline->toDateString()));
    }

    private function send(string $eventId, ReminderKind $kind, string $today): int
    {
        return DB::transaction(function () use ($eventId, $kind, $today) {
            // Verrou : ni annulation, ni report, ni second planificateur pendant l'envoi.
            $event = Event::lockForUpdate()->findOrFail($eventId);

            if ($event->status !== EventStatus::Published || ! in_array($kind, $this->due($event, $today), true)) {
                return 0;
            }

            $target = ($kind === ReminderKind::EventDay ? $event->starts_on : $event->entry_deadline)->toDateString();
            $key = ['event_id' => $event->id, 'kind' => $kind->value, 'target_date' => $target];

            if (DB::table('event_reminders')->where($key)->exists()) {
                return 0;
            }

            $count = $kind === ReminderKind::EventDay ? $this->remindDay($event) : $this->remindDeadline($event, $today);
            DB::table('event_reminders')->insert([...$key, 'id' => (string) Str::ulid(), 'recipients_count' => $count, 'created_at' => now()]);

            if ($count > 0) {
                $this->audit->record($kind === ReminderKind::EventDay ? 'evenement.rappel_jour' : 'evenement.rappel_limite', null, $event, ['destinataires' => $count]);
            }

            return $count;
        });
    }

    /** Aux seuls clubs qui ont encore quelque chose à faire. */
    private function remindDeadline(Event $event, string $today): int
    {
        $entries = $event->activeEntries()->get(['club_id', 'status'])->groupBy('club_id');
        $deadline = match ($this->daysLeft($event, $today)) {
            0 => Phrase::of('aujourd\'hui'),
            1 => Phrase::of('demain'),
            default => $event->entry_deadline,
        };
        $url = route('events.show', $event, absolute: false);
        $count = 0;

        foreach ($this->managersByClub() as $clubId => $managers) {
            $club = $managers->first()->club;
            $unpaid = $entries->get($clubId, collect())->where('status', EntryStatus::Unpaid)->count();

            [$title, $body] = match (true) {
                ! $entries->has($clubId) => [Phrase::of('Engagements bientôt fermés'), Phrase::of(':title · :club n\'a engagé personne. Dernier jour : :deadline.', ['title' => $event->title, 'club' => $club->name, 'deadline' => $deadline])],
                $unpaid > 0 => [
                    $unpaid > 1 ? Phrase::of(':unpaid engagements à payer', ['unpaid' => $unpaid]) : Phrase::of('Engagement à payer'),
                    Phrase::of(':title · :club. Dernier jour pour payer : :deadline.', ['title' => $event->title, 'club' => $club->name, 'deadline' => $deadline]),
                ],
                default => [null, null],
            };

            if ($title !== null) {
                $count += $this->notify($managers->pluck('user'), $title, $body, $url);
            }
        }

        return $count;
    }

    /** Aux clubs engagés, puis à chaque personne attendue qui a un compte. */
    private function remindDay(Event $event): int
    {
        $entries = $event->entries()->with('athlete')->whereIn('status', AccreditationService::ACCREDITED)->get();
        $byClub = $entries->groupBy('club_id');
        $count = 0;

        foreach ($this->managersByClub()->intersectByKeys($byClub) as $clubId => $managers) {
            $people = $byClub[$clubId]->count();
            $count += $this->notify($managers->pluck('user'), Phrase::of('Aujourd\'hui : :title', ['title' => $event->title]),
                Phrase::of(':place · :club : :people', ['place' => $event->place, 'club' => $managers->first()->club->name,
                    'people' => $people > 1 ? Phrase::of(':people personnes attendues.', ['people' => $people]) : Phrase::of('1 personne attendue.')]),
                route('events.show', $event, absolute: false));
        }

        // Une personne proposée par son club puis désignée ne reçoit qu'un message.
        $roles = $entries->toBase()->map(fn (Entry $entry): array => [$entry->user_id ?? $entry->athlete?->user_id, Phrase::label($entry->function)])
            ->concat($event->designations()->get()->toBase()->map(fn (RoleAssignment $designation): array => [$designation->user_id, Phrase::label($designation->role)]))
            ->whereNotNull(0)->groupBy(0)->map(fn (Collection $rows): array => $rows->pluck(1)->unique(fn (Phrase $role): string => (string) $role)->values()->all());
        $users = User::where('status', AccountStatus::Active)->findMany($roles->keys());

        foreach ($users as $user) {
            $count += $this->notify(collect([$user]), Phrase::of('Aujourd\'hui : :title', ['title' => $event->title]), Phrase::of(':place · Votre rôle : :roles.', ['place' => $event->place, 'roles' => $roles[$user->id]]),
                route('calendar.show', $event, absolute: false));
        }

        return $count;
    }

    /** Responsables actifs des clubs actifs. @return Collection<string, Collection<int, RoleAssignment>> */
    private function managersByClub(): Collection
    {
        return RoleAssignment::with(['user', 'club'])
            ->where(['role' => Role::ClubManager, 'scope_type' => ScopeType::Club])
            ->whereIn('scope_id', Club::where('active', true)->select('id'))
            ->whereHas('user', fn ($query) => $query->where('status', AccountStatus::Active))
            ->get()->toBase()->groupBy('scope_id');
    }

    /** Alerte dans l'application, avec copie par e-mail : on ne l'ouvre pas forcément à temps. @param Collection<int, User> $users */
    private function notify(Collection $users, string|Phrase $title, string|Phrase $body, string $url): int
    {
        Notification::send($users, new InAppNotification($title, $body, 'calendar', $url));
        Notification::send($users, new AnnouncementNotification($title, $body));

        return $users->count();
    }
}
