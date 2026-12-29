<?php

namespace App\Livewire\Competition;

use App\Enums\ContestState;
use App\Enums\EventType;
use App\Models\Event;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use App\Services\Competition\DrawService;
use App\Services\Competition\ScheduleService;
use App\Services\Identity\AccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Pupitre d'un tatami (CMP-10 à CMP-13) : staff désigné pour cet événement, ou fédération.
 * Cette page choisit le combat ; resources/js/desk.js conduit le combat affiché.
 */
#[Layout('layouts.screen')]
class Desk extends Component
{
    #[Locked]
    public string $eventId;

    #[Locked]
    public int $tatami;

    /** Prochain combat du tatami, lu par la page sans la redessiner. */
    #[Locked]
    public ?string $nextId = null;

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

    public function callNext(string $contestId, ScheduleService $schedule, CallService $calls): void
    {
        $this->resetErrorBag();
        $calls->call(Auth::user(), $schedule->contests($this->event())->findOrFail($contestId));
    }

    public function render(ScheduleService $schedule, DeskService $desk, CallService $calls, AccessService $access): View
    {
        $event = $this->event();
        abort_unless($access->canRunCompetition(Auth::user(), $event->id), 403);
        $count = $desk->tatamis($event);
        abort_unless($this->tatami >= 1 && $this->tatami <= $count, 404);
        $contest = $desk->current($event, $this->tatami)?->load(['white.athlete', 'white.club.region', 'blue.athlete', 'blue.club.region', 'referees.user']);
        $ready = $contest?->white && $contest->blue;
        $next = $calls->board($event)['tatamis'][$this->tatami]['next'] ?? collect();
        [$this->nextId, $this->nextNumber, $this->nextCategory] = [$next->first()?->id, $next->first()?->number, $next->first()?->draw->category->weightLabel()];

        return view('competition.desk', [
            'event' => $event,
            'count' => $count,
            'contest' => $contest,
            'ready' => $ready,
            'desk' => $ready ? $desk->show(Auth::user(), $contest) : null,
            'next' => $next->first(),
            // On n'appelle pas le suivant pendant un combat qui peut encore se jouer.
            'free' => DrawService::isOpen($event) && (! $ready || $contest->state === ContestState::Finished),
        ])->title(__('Pupitre :tatami · :title', ['tatami' => $this->tatami, 'title' => $event->title]));
    }

    private function event(): Event
    {
        return Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);
    }
}
