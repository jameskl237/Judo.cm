<?php

namespace App\Livewire\Competition;

use App\Enums\EventType;
use App\Models\Event;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Tableau d'affichage public d'un tatami (CMP-15), pour la télévision de la salle : lecture seule, sans compte.
 * Cette page choisit le combat ; resources/js/scoreboard.js suit le pupitre.
 */
#[Layout('layouts.screen')]
class Scoreboard extends Component
{
    #[Locked]
    public string $eventId;

    #[Locked]
    public int $tatami;

    /** Numéro du combat suivant, lu par la page sans la redessiner. */
    #[Locked]
    public ?int $nextNumber = null;

    /** Les numéros recommencent à 1 dans chaque catégorie : on la montre avec le numéro. */
    #[Locked]
    public ?string $nextCategory = null;

    public function mount(Event $event, int $tatami): void
    {
        [$this->eventId, $this->tatami] = [$event->id, $tatami];
    }

    #[On('echo:competition.{eventId},.contest.called')]
    #[On('echo:competition.{eventId},.contest.reopened')]
    public function called(): void {}

    public function render(DeskService $desk, CallService $calls): View
    {
        $event = Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);
        abort_unless($this->tatami >= 1 && $this->tatami <= $desk->tatamis($event), 404);
        $contest = $calls->isVisible($event) ? $desk->current($event, $this->tatami)?->load(['white.athlete', 'white.club.region', 'blue.athlete', 'blue.club.region']) : null;

        $next = ($calls->board($event)['tatamis'][$this->tatami]['next'] ?? collect())->first();
        [$this->nextNumber, $this->nextCategory] = [$next?->number, $next?->draw->category->weightLabel()];

        return view('competition.scoreboard', [
            'event' => $event,
            'contest' => $contest,
            'board' => $contest ? $desk->watch($contest) : null,
            'next' => $next,
        ])->title(__('Tatami :tatami · :title', ['tatami' => $this->tatami, 'title' => $event->title]));
    }
}
