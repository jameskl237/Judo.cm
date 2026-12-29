<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contest;
use App\Models\ContestReferee;
use App\Models\Entry;
use App\Models\Event;
use App\Services\Competition\CallService;
use App\Services\Competition\RefereeService;
use App\Services\Competition\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Ordre de passage, public, et organisation des combats, pour le staff désigné et la fédération. */
class ScheduleController extends Controller
{
    public function __construct(private ScheduleService $schedule, private RefereeService $referees, private CallService $calls) {}

    /** Public : l'ordre de passage par tatami. day : une autre journée. Vide tant que la répartition n'est pas prête. */
    public function show(Request $request, string $event): JsonResponse
    {
        $board = $this->calls->board(Event::public()->findOrFail($event), $request->string('day')->toString());
        $side = fn (?Entry $entry, ?string $from): array => $entry ? ['athlete' => ['id' => $entry->athlete_id, 'name' => $entry->person_name], 'club' => $entry->club->only(['id', 'name'])] : ['from' => $from];
        $row = fn (?Contest $contest): ?array => $contest ? [
            'id' => $contest->id, 'number' => $contest->number, 'category' => $contest->draw->category->only(['id', 'label']), 'label' => $contest->label(),
            'white' => $side($contest->white, $contest->white_from), 'blue' => $side($contest->blue, $contest->blue_from),
            'planned_at' => $contest->planned_at->toIso8601String(), 'expected_at' => ($board['expected'][$contest->id] ?? null)?->toIso8601String(), 'called_at' => $contest->called_at?->toIso8601String(),
        ] : null;

        return response()->json(['data' => [
            'day' => $board['day'], 'days' => $board['days'],
            'tatamis' => array_map(fn (int $number, array $queue): array => ['tatami' => $number, 'current' => $row($queue['current']), 'next' => $queue['next']->map($row)->all()], array_keys($board['tatamis']), $board['tatamis']),
        ]]);
    }

    public function call(Request $request, Contest $contest): Response
    {
        $this->calls->call($request->user(), $contest);

        return response()->noContent();
    }

    public function cancelCall(Request $request, Contest $contest): Response
    {
        $this->calls->cancel($request->user(), $contest);

        return response()->noContent();
    }

    public function configure(Request $request, Event $event): JsonResponse
    {
        return $this->answer($this->schedule->configure($request->user(), $event, $request->all()));
    }

    public function store(Request $request, Event $event): JsonResponse
    {
        return $this->answer($this->schedule->plan($request->user(), $event));
    }

    /** move : up ou down ; ou tatami. */
    public function move(Request $request, Contest $contest): JsonResponse
    {
        $this->schedule->move($request->user(), $contest, $request->only(['move', 'tatami']));

        return $this->answer($contest->draw->event->refresh());
    }

    /** restart : oublie les choix déjà faits. */
    public function completeReferees(Request $request, Event $event): JsonResponse
    {
        $this->referees->complete($request->user(), $event, $request->boolean('restart'));

        return $this->answer($event->refresh());
    }

    /** position (1 : arbitre central) et user_id, vide pour libérer la place. */
    public function assignReferee(Request $request, Contest $contest): JsonResponse
    {
        $this->referees->assign($request->user(), $contest, $request->only(['position', 'user_id']));

        return $this->answer($contest->draw->event->refresh());
    }

    private function answer(Event $event): JsonResponse
    {
        return response()->json(['data' => [
            'settings' => $this->schedule->settings($event),
            // Vide : la répartition est à faire ou à refaire.
            'planned_at' => $event->contests_planned_at?->toIso8601String(),
            'contests' => $this->schedule->contests($event)->with('referees.user')->orderBy('planned_at')->orderBy('tatami')->get()->map(fn (Contest $contest): array => [
                'id' => $contest->id, 'number' => $contest->number, 'category' => $contest->draw->category->only(['id', 'label']), 'label' => $contest->label(),
                'day' => $this->schedule->day($event, $contest->draw->category), 'minutes' => $this->schedule->minutes($event, $contest->draw->category),
                'tatami' => $contest->tatami, 'order' => $contest->running_order, 'planned_at' => $contest->planned_at?->toIso8601String(),
                'referees' => $contest->referees->map(fn (ContestReferee $place): array => ['position' => $place->position, 'user_id' => $place->user_id, 'name' => $place->user->full_name]),
            ]),
        ]]);
    }
}
