<?php

namespace App\Services\Competition;

use App\Enums\LicenceStatus;
use App\Enums\Role;
use App\Enums\ScopeType;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Contest;
use App\Models\ContestReferee;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Licence;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Arbitres de chaque combat (CMP-08), choisis parmi ceux que le président a désignés pour l'événement. */
class RefereeService
{
    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private ScheduleService $schedule,
        private RefereeEngine $engine,
    ) {}

    /**
     * Remplit les places vides et remplace les arbitres qui ne conviennent plus. $restart : repart de zéro.
     *
     * @return int le nombre de places que personne ne peut tenir
     */
    public function complete(User $actor, Event $event, bool $restart = false): int
    {
        $this->authorize($actor, $event);

        return DB::transaction(function () use ($actor, $event, $restart) {
            $event = $this->lock($event);
            $referees = $this->clubIds($event);

            if ($referees === []) {
                throw ValidationException::withMessages(['referees' => __('Aucun arbitre désigné : le président doit d\'abord les désigner pour cet événement.')]);
            }

            $contests = $this->contests($event);
            // Les combats déjà appelés gardent leurs arbitres.
            $open = $contests->whereNull('called_at');
            $before = $this->places($restart ? $contests->whereNotNull('called_at') : $contests);
            $count = $this->schedule->settings($event)['referees'];
            $places = $this->engine->complete($this->rows($event, $contests), $referees, $before, $count);

            foreach ($open as $contest) {
                $this->store($contest, $places[$contest->id] ?? []);
            }

            $empty = $open->count() * $count - array_sum(array_map(count(...), array_intersect_key($places, $open->keyBy('id')->all())));
            $this->audit->record('combats.arbitres', $actor, $event, ['combats' => $open->count(), 'arbitres' => count($referees), 'places_vides' => $empty, 'depuis_zero' => $restart]);

            return $empty;
        });
    }

    /** Choix à la main d'une place. user_id vide : la libère. @param array<string, mixed> $input position et user_id */
    public function assign(User $actor, Contest $contest, array $input): void
    {
        $event = $contest->draw->event;
        $this->authorize($actor, $event);

        DB::transaction(function () use ($actor, $contest, $event, $input) {
            $event = $this->lock($event);
            $data = Validator::make($input, [
                'position' => ['required', 'integer', 'between:1,'.$this->schedule->settings($event)['referees']],
                'user_id' => ['present', 'nullable', 'string'],
            ])->validate();
            $contests = $this->contests($event);
            $contest = $contests->find($contest->id) ?? throw ValidationException::withMessages(['referees' => __('Ce combat n\'est pas réparti.')]);
            [$position, $userId] = [(int) $data['position'], $data['user_id']];
            $places = $this->places($contests);
            $mine = $places[$contest->id] ?? [];

            if (($mine[$position] ?? null) === $userId) {
                return;
            }

            if ($userId !== null) {
                $referees = $this->clubIds($event);
                $obstacle = isset($referees[$userId]) ? $this->engine->obstacles($this->rows($event, $contests), $referees, $places)[$contest->id][$userId] ?? null : 'unknown';
                $message = match (true) {
                    $obstacle === 'unknown' => __('Cette personne n\'est pas désignée comme arbitre pour cet événement.'),
                    $obstacle === RefereeEngine::SAME_CLUB => __('Cet arbitre est du même club qu\'un des combattants.'),
                    $obstacle === RefereeEngine::BUSY => __('Cet arbitre a déjà un combat à cette heure.'),
                    in_array($userId, $mine, true) => __('Cet arbitre est déjà sur ce combat.'),
                    default => null,
                };
                if ($message) {
                    throw ValidationException::withMessages(['referees' => $message]);
                }
                $mine[$position] = $userId;
            } else {
                unset($mine[$position]);
            }

            $this->store($contest, $mine);
            $this->audit->record('combats.arbitre', $actor, $event, [
                'categorie' => Phrase::french(fn (): string => $contest->draw->category->label), 'combat' => $contest->number, 'place' => Phrase::french(fn (): string => ContestReferee::role($position)), 'compte' => $userId,
            ]);
        });
    }

    /**
     * Tout ce qu'il faut à l'écran : arbitres désignés, leurs clubs, leur charge, et ce qui ne va pas.
     *
     * @return array{people: Collection<int, User>, clubs: array<string, list<string>>, loads: array<string, int>, obstacles: array<string, array<string, string>>, problems: array<string, list<string>>}
     */
    public function overview(Event $event): array
    {
        $contests = $this->contests($event);
        $clubIds = $this->clubIds($event);
        $places = $this->places($contests);
        $names = Club::findMany(array_unique(array_merge([], ...array_values($clubIds))))->pluck('name', 'id');
        // Un arbitre dont la désignation a été retirée reste signalé sur ses combats.
        $people = User::findMany([...array_keys($clubIds), ...array_merge([], ...array_map(array_values(...), array_values($places)))])->sortBy('last_name')->keyBy('id');
        $obstacles = $this->engine->obstacles($this->rows($event, $contests), $clubIds, array_map(fn (array $row): array => array_intersect($row, array_keys($clubIds)), $places));
        $problems = [];

        foreach ($places as $contestId => $row) {
            foreach ($row as $userId) {
                $reason = ! isset($clubIds[$userId]) ? __('n\'est plus désigné') : match ($obstacles[$contestId][$userId] ?? null) {
                    RefereeEngine::SAME_CLUB => __('est du club d\'un combattant'),
                    RefereeEngine::BUSY => __('a un autre combat à cette heure'),
                    default => null,
                };
                if ($reason) {
                    $problems[$contestId][] = "{$people[$userId]->full_name} {$reason}.";
                }
            }
        }

        return [
            'people' => $people->only(array_keys($clubIds))->keyBy('id'),
            'clubs' => array_map(fn (array $ids): array => array_map(fn (string $id): string => $names[$id], $ids), $clubIds),
            'loads' => array_count_values(array_merge([], ...array_map(array_values(...), array_values($places)))),
            'obstacles' => $obstacles,
            'problems' => $problems,
        ];
    }

    /**
     * Les clubs d'un arbitre : sa licence, son engagement ici, ses rôles de coach ou de responsable, sa fiche d'athlète.
     *
     * @return array<string, list<string>> arbitre désigné => clubs ; liste vide : club inconnu
     */
    private function clubIds(Event $event): array
    {
        $ids = $event->designations()->where('role', Role::Referee)->pluck('user_id')->unique()->sort()->values();
        $day = $event->starts_on->toDateString();
        $pairs = [
            ...Licence::whereIn('user_id', $ids)->where('status', '!=', LicenceStatus::Refused)
                ->whereHas('season', fn ($query) => $query->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day))->get(['user_id', 'club_id']),
            ...Entry::whereIn('user_id', $ids)->where('event_id', $event->id)->get(['user_id', 'club_id']),
            ...Athlete::whereIn('user_id', $ids)->get(['user_id', 'club_id']),
            ...RoleAssignment::whereIn('user_id', $ids)->where('scope_type', ScopeType::Club)->whereNotNull('scope_id')->get(['user_id', 'scope_id as club_id']),
        ];
        $clubs = $ids->mapWithKeys(fn (string $id): array => [$id => []])->all();

        foreach ($pairs as $pair) {
            if ($pair->club_id !== null && ! in_array($pair->club_id, $clubs[$pair->user_id], true)) {
                $clubs[$pair->user_id][] = $pair->club_id;
            }
        }

        return $clubs;
    }

    /** Combats répartis, dans l'ordre de passage. @return Collection<int, Contest> */
    private function contests(Event $event): Collection
    {
        return $this->schedule->contests($event)->with(['white', 'blue', 'referees'])->whereNotNull('planned_at')->orderBy('planned_at')->orderBy('tatami')->get();
    }

    /** @param Collection<int, Contest> $contests @return array<string, array<int, string>> */
    private function places(Collection $contests): array
    {
        return $contests->mapWithKeys(fn (Contest $contest): array => [$contest->id => $contest->referees->pluck('user_id', 'position')->all()])->filter()->all();
    }

    /** @param Collection<int, Contest> $contests @return list<array<string, mixed>> */
    private function rows(Event $event, Collection $contests): array
    {
        $possible = [];
        foreach ($contests->groupBy('draw_id') as $drawId => $group) {
            [$byNumber, $byPool] = [[], []];
            // Un combat n'attend que des combats de numéro plus petit.
            foreach ($group->sortBy('number') as $contest) {
                $clubs = $this->fighterClubs($contest);
                foreach (array_filter([$contest->white_from, $contest->blue_from]) as $from) {
                    [$kind, $target] = explode(':', $from);
                    array_push($clubs, ...($kind === 'pool' ? $byPool[$target] ?? [] : $byNumber[$target] ?? []));
                }
                $possible[$contest->id] = $byNumber[$contest->number] = array_values(array_unique($clubs));
                if ($contest->pool !== null) {
                    $byPool[$contest->pool] = [...$byPool[$contest->pool] ?? [], ...$clubs];
                }
            }
        }

        return $contests->toBase()->map(fn (Contest $contest): array => [
            'id' => $contest->id, 'start' => $contest->planned_at->getTimestamp(), 'tatami' => $contest->tatami,
            'end' => $contest->planned_at->addMinutes($this->schedule->minutes($event, $contest->draw->category))->getTimestamp(),
            'clubs' => $this->fighterClubs($contest), 'possible' => $possible[$contest->id],
        ])->values()->all();
    }

    /** @return list<string> */
    private function fighterClubs(Contest $contest): array
    {
        return array_values(array_filter([$contest->white?->club_id, $contest->blue?->club_id]));
    }

    /** @param array<int, string> $places */
    private function store(Contest $contest, array $places): void
    {
        $current = $contest->referees->pluck('user_id', 'position')->sortKeys()->all();
        ksort($places);

        if ($current === $places) {
            return;
        }

        $contest->referees()->delete();
        foreach ($places as $position => $userId) {
            (new ContestReferee)->forceFill(['contest_id' => $contest->id, 'user_id' => $userId, 'position' => $position])->save();
        }
    }

    private function lock(Event $event): Event
    {
        $event = Event::lockForUpdate()->findOrFail($event->id);

        if (! DrawService::isOpen($event)) {
            throw ValidationException::withMessages(['referees' => __('Les arbitres s\'affectent pour une compétition publiée, ni annulée ni terminée.')]);
        }

        if ($event->contests_planned_at === null) {
            throw ValidationException::withMessages(['referees' => __('Répartissez d\'abord les combats : les arbitres dépendent des heures.')]);
        }

        return $event;
    }

    private function authorize(User $actor, Event $event): void
    {
        throw_unless($this->access->canRunCompetition($actor, $event->id), AuthorizationException::class, __('Vous n\'êtes pas désigné pour organiser les combats de cet événement.'));
    }
}
