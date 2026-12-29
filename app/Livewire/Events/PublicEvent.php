<?php

namespace App\Livewire\Events;

use App\Models\Event;
use App\Services\Competition\CallService;
use App\Services\Competition\DrawService;
use App\Services\Competition\ResultsService;
use App\Services\Events\EntryService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Fiche publique, avec les engagés validés une fois la liste publiée (EVT-08). */
#[Layout('layouts.public')]
class PublicEvent extends Component
{
    #[Locked]
    public string $eventId;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    public function render(EntryService $entries, DrawService $draws, CallService $calls, ResultsService $results): View
    {
        $event = Event::public()->with(['region', 'categories', 'minGrade'])->findOrFail($this->eventId);

        return view('events.public-event', [
            'event' => $event,
            'hasOrder' => $calls->isVisible($event),
            'hasResults' => $results->hasStarted($event),
            'hasDraws' => $draws->public($event)->exists(),
            'entries' => $entries->published($event)->sortBy('athlete.last_name')->groupBy('event_category_id'),
        ])->title($event->title);
    }
}
