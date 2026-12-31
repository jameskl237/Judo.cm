<?php

namespace App\Livewire\Competition;

use App\Enums\EventType;
use App\Http\Resources\DrawResource;
use App\Models\Draw;
use App\Models\Event;
use App\Services\Competition\DrawReveal;
use App\Services\Competition\DrawService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Tirage animé sur grand écran (CMP-05) : seuls les tirages publiés, ouvert sans compte.
 * Cette page choisit la catégorie ; resources/js/draw-show.js la déroule.
 */
#[Layout('layouts.screen')]
class DrawScreen extends Component
{
    #[Locked]
    public string $eventId;

    #[Url(as: 'categorie')]
    public string $category = '';

    /** Enchaîne les catégories sans intervention. */
    #[Url(as: 'suite')]
    public bool $chain = false;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    public function open(string $category, bool $chain = false): void
    {
        [$this->category, $this->chain] = [$category, $chain];
    }

    /** La catégorie suivante, ou la liste après la dernière. */
    public function next(DrawService $draws): void
    {
        $ids = $this->published($draws)->pluck('event_category_id');
        $index = $ids->search($this->category);
        $this->open($index === false ? '' : (string) $ids->get($index + 1), $this->chain);
    }

    public function render(DrawService $draws, DrawReveal $reveal): View
    {
        $published = $this->published($draws);
        $draw = $published->firstWhere('event_category_id', $this->category)?->load(DrawResource::RELATIONS);

        return view('competition.draw-screen', [
            'event' => $this->event(), 'published' => $published, 'draw' => $draw, 'reveal' => $draw ? $reveal->of($draw) : null,
        ])->title(__('Tirage animé · :title', ['title' => $this->event()->title]));
    }

    /** @return Collection<int, Draw> */
    private function published(DrawService $draws): Collection
    {
        return $draws->public($this->event())->with('category')->get()->toBase()->sortBy('category.position')->values();
    }

    private function event(): Event
    {
        return Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);
    }
}
