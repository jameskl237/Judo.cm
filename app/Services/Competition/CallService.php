<?php

namespace App\Services\Competition;

use App\Enums\ContestState;
use App\Enums\EventStatus;
use App\Events\ContestCalled;
use App\Models\Contest;
use App\Models\Event;
use App\Models\User;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Appel des combats et ordre de passage (CMP-09). Le staff appelle ; tout le monde peut lire. */
class CallService
{
    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private ScheduleService $schedule,
    ) {}

    /** Appelle le prochain combat de son tatami. */
    public function call(User $actor, Contest $contest): void
    {
        $this->change($actor, $contest, function (Event $event, Collection $contests, Contest $contest) use ($actor): void {
            $next = $contests->where('tatami', $contest->tatami)->first(fn (Contest $other): bool => $other->isWaiting());

            if ($contest->called_at !== null || ! $contest->is($next)) {
                $this->refuse($contest->called_at ? __('Ce combat est déjà appelé.') : __('Ce n\'est pas le prochain combat du tatami :tatami.', ['tatami' => $contest->tatami]));
            }

            if ($running = $this->schedule->contests($event)->where(['tatami' => $contest->tatami, 'state' => ContestState::InProgress])->first()) {
                $this->refuse(__('Le combat :number est en cours au pupitre : confirmez d\'abord son résultat.', ['number' => $running->number]));
            }

            if ($this->schedule->day($event, $contest->draw->category) > Event::today()) {
                $this->refuse(__('Les combats s\'appellent le jour prévu, pas avant.'));
            }

            if (! $contest->white_entry_id || ! $contest->blue_entry_id) {
                $waiting = $this->schedule->contests($event)->where('draw_id', $contest->draw_id)->where('state', '!=', ContestState::Finished)->orderBy('number')->get()
                    ->first(fn (Contest $other): bool => $contest->comesFrom($other));
                $this->refuse($waiting ? __('Le résultat du combat :number:choice doit être validé avant : il désigne un des combattants.', ['number' => $waiting->number, 'choice' => $waiting->tatami ? __(', sur le tatami :tatami,', ['tatami' => $waiting->tatami]) : ''])
                    : __('Les deux combattants ne sont pas encore connus.'));
            }

            $contest->forceFill(['called_at' => now()])->save();
            $this->audit->record('combats.appel', $actor, $event, $this->details($contest));
            ContestCalled::dispatch($event->id, $contest);
        });
    }

    /** Appel fait par erreur : seul le dernier du tatami s'annule. */
    public function cancel(User $actor, Contest $contest): void
    {
        $this->change($actor, $contest, function (Event $event, Collection $contests, Contest $contest) use ($actor): void {
            if (! $contest->is($contests->where('tatami', $contest->tatami)->whereNotNull('called_at')->last())) {
                $this->refuse(__('Seul le dernier combat appelé du tatami peut être annulé.'));
            }

            if ($contests->contains(fn (Contest $other): bool => $other->called_at !== null && $other->draw_id === $contest->draw_id && $other->comesFrom($contest))) {
                $this->refuse(__('Un combat qui dépend de celui-ci est déjà appelé.'));
            }

            // Le pupitre a pu lancer le combat entre-temps.
            $contest = Contest::lockForUpdate()->with('draw.category')->findOrFail($contest->id);

            if ($contest->state !== ContestState::Pending) {
                $this->refuse(__('Ce combat a commencé au pupitre : son appel ne s\'annule plus.'));
            }

            $contest->forceFill(['called_at' => null])->save();
            $this->audit->record('combats.appel_annule', $actor, $event, $this->details($contest));
        });
    }

    /** L'ordre est public une fois la répartition à jour, et le reste dès que la compétition a commencé. */
    public function isVisible(Event $event): bool
    {
        return $event->status === EventStatus::Published && $this->schedule->contests($event)->whereNotNull('tatami')
            ->when($event->contests_planned_at === null, fn ($query) => $query->whereNotNull('called_at'))->exists();
    }

    /**
     * L'ordre de passage d'une journée : aujourd'hui si elle compte, sinon la prochaine.
     *
     * @return array{day: ?string, days: list<string>, tatamis: array<int, array{current: ?Contest, next: Collection<int, Contest>}>, expected: array<string, CarbonImmutable>}
     */
    public function board(Event $event, ?string $day = null): array
    {
        if (! $this->isVisible($event)) {
            return ['day' => null, 'days' => [], 'tatamis' => [], 'expected' => []];
        }

        $byDay = $this->schedule->contests($event)->with(['white.athlete', 'white.club', 'blue.athlete', 'blue.club'])->whereNotNull('tatami')->orderBy('running_order')->get()
            ->groupBy(fn (Contest $contest): string => $this->schedule->day($event, $contest->draw->category))->sortKeys();
        $days = $byDay->keys()->all();
        $day = in_array($day, $days, true) ? $day : ($byDay->keys()->first(fn (string $date): bool => $date >= Event::today()) ?? end($days));
        [$tatamis, $expected] = [[], []];

        foreach ($byDay[$day]->groupBy('tatami')->sortKeys() as $number => $queue) {
            // Un résultat rouvert redevient le combat en cours.
            $current = $queue->firstWhere('state', ContestState::InProgress) ?? $queue->whereNotNull('called_at')->last();
            $next = $queue->filter(fn (Contest $contest): bool => $contest->isWaiting())->values();
            $tatamis[$number] = ['current' => $current, 'next' => $next];
            $expected += $this->expected($day, $current, $next);
        }

        return ['day' => $day, 'days' => $days, 'tatamis' => $tatamis, 'expected' => $expected];
    }

    /**
     * Heure probable : l'heure prévue, décalée du retard ou de l'avance du tatami.
     *
     * @param  Collection<int, Contest>  $next
     * @return array<string, CarbonImmutable>
     */
    private function expected(string $day, ?Contest $current, Collection $next): array
    {
        if ($next->isEmpty()) {
            return [];
        }

        $seconds = 0;
        if ($day === Event::today()) {
            $late = now()->getTimestamp() - $next->first()->planned_at->getTimestamp();
            $seconds = max($late, $current ? $current->called_at->getTimestamp() - $current->planned_at->getTimestamp() : 0);
        }

        return $next->mapWithKeys(fn (Contest $contest): array => [$contest->id => $contest->planned_at->addSeconds($seconds)])->all();
    }

    /** @param callable(Event, Collection<int, Contest>, Contest): void $action */
    private function change(User $actor, Contest $contest, callable $action): void
    {
        $event = $contest->draw->event;
        throw_unless($this->access->canRunCompetition($actor, $event->id), AuthorizationException::class, __('Vous n\'êtes pas désigné pour appeler les combats de cet événement.'));

        DB::transaction(function () use ($event, $contest, $action) {
            $event = Event::lockForUpdate()->findOrFail($event->id);

            if (! DrawService::isOpen($event)) {
                $this->refuse(__('Les combats s\'appellent pour une compétition publiée, ni annulée ni terminée.'));
            }

            // Une journée après l'autre : chaque tatami reprend au premier combat de la suivante.
            $contests = $this->schedule->contests($event)->whereNotNull('tatami')->get();
            $day = fn (Contest $row): string => $this->schedule->day($event, $row->draw->category);
            $contest = $contests->find($contest->id) ?? $this->refuse(__('Ce combat n\'est pas réparti.'));
            $action($event, $contests->filter(fn (Contest $row): bool => $day($row) === $day($contest))->sortBy('running_order')->values(), $contest);
        });
    }

    /** @return array<string, mixed> */
    private function details(Contest $contest): array
    {
        return ['categorie' => Phrase::french(fn (): string => $contest->draw->category->label), 'combat' => $contest->number, 'tatami' => $contest->tatami];
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['schedule' => $message]);
    }
}
