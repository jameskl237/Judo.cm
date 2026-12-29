<?php

namespace App\Livewire\Competition;

use App\Enums\EventType;
use App\Models\Event;
use App\Services\Competition\CallService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Écran d'appel de la salle (CMP-09), ouvert en plein écran sur un grand affichage. */
#[Layout('layouts.screen')]
class CallScreen extends Component
{
    #[Locked]
    public string $eventId;

    /** « 1,2 » : seulement ces tatamis. Vide : tous. */
    #[Url(as: 'tatamis')]
    public string $only = '';

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    /** Un nouvel appel suffit à redessiner l'écran. */
    #[On('echo:competition.{eventId},.contest.called')]
    public function called(): void {}

    public function render(CallService $calls): View
    {
        $event = Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);
        $board = $calls->board($event);
        $only = array_filter(array_map(intval(...), explode(',', $this->only)));

        return view('competition.call-screen', [
            ...$board, 'event' => $event, 'tatamis' => $only ? array_intersect_key($board['tatamis'], array_flip($only)) : $board['tatamis'],
        ])->title(__('Écran d\'appel · :title', ['title' => $event->title]));
    }
}
