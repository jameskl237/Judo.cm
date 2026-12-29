<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contest;
use App\Models\ContestReferee;
use App\Models\Event;
use App\Services\Competition\RefereeService;
use App\Services\Competition\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Organisation des combats, pour le staff désigné et la fédération. */
class ScheduleController extends Controller
{
    public function __construct(private ScheduleService $schedule, private RefereeService $referees) {}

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
