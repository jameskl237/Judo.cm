<?php

namespace App\Livewire\Competition;

use App\Enums\EventType;
use App\Models\Contest;
use App\Models\Event;
use App\Services\Competition\DeskService;
use App\Services\Competition\ResultsService;
use App\Services\Media\VideoStreamService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Résultats en direct et podiums (CMP-20), ouverts à tous. resources/js/live.js suit le score des combats en cours. */
#[Layout('layouts.public')]
class Results extends Component
{
    #[Locked]
    public string $eventId;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    #[On('echo:competition.{eventId},.contest.called')]
    #[On('echo:competition.{eventId},.contest.ended')]
    #[On('echo:competition.{eventId},.contest.reopened')]
    public function changed(): void {}

    public function render(ResultsService $results, DeskService $desk, VideoStreamService $streams): View
    {
        $event = Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);

        return view('competition.results', [
            'event' => $event,
            'filmed' => $streams->live($event)->isNotEmpty(),
            'started' => $results->hasStarted($event),
            'categories' => $results->categories($event),
            'live' => $results->live($event)->map(fn (Contest $contest): array => ['contest' => $contest, 'state' => $desk->watch($contest)]),
            'latest' => $results->latest($event),
        ])->title(__('Résultats · :title', ['title' => $event->title]));
    }
}
