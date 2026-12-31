<?php

namespace App\Livewire\Competition;

use App\Models\Contest;
use App\Models\Event;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use App\Services\Competition\ResultsService;
use App\Services\Competition\SpotlightService;
use App\Services\Media\VideoStreamService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Entrée du direct, ouverte à tous : les compétitions du jour, sinon les prochaines et les derniers résultats. */
#[Layout('layouts.public')]
#[Title('Direct')]
class LiveNow extends Component
{
    public function render(SpotlightService $spotlight, ResultsService $results, DeskService $desk, CallService $calls, VideoStreamService $streams): View
    {
        $today = $spotlight->today();

        return view('competition.live-now', [
            'competitions' => $today->toBase()->map(fn (Event $event): array => [
                'event' => $event,
                'filmed' => $streams->live($event)->isNotEmpty(),
                'started' => $results->hasStarted($event),
                'hasOrder' => $calls->isVisible($event),
                'contests' => $results->live($event)->map(fn (Contest $contest): array => ['contest' => $contest, 'state' => $desk->watch($contest)]),
            ]),
            'next' => $today->isEmpty() ? $spotlight->next() : collect(),
            'recent' => $today->isEmpty() ? $spotlight->recent() : collect(),
        ]);
    }
}
