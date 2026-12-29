<?php

namespace App\Livewire\Competition;

use App\Http\Resources\DrawResource;
use App\Models\Event;
use App\Services\Competition\DrawService;
use App\Services\Competition\ResultsService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Tirages publiés, ouverts à tous. */
#[Layout('layouts.public')]
class PublicDraws extends Component
{
    #[Locked]
    public string $eventId;

    #[Url(as: 'categorie')]
    public string $category = '';

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    #[On('echo:competition.{eventId},.contest.called')]
    #[On('echo:competition.{eventId},.contest.ended')]
    #[On('echo:competition.{eventId},.contest.reopened')]
    public function changed(): void {}

    public function render(DrawService $draws, ResultsService $results): View
    {
        $event = Event::public()->findOrFail($this->eventId);
        $published = $draws->public($event)->with('category')->get()->sortBy('category.position');
        // Une catégorie dont le tirage vient d'être retiré n'en montre pas une autre à sa place.
        $draw = $this->category === '' ? $published->first() : $published->firstWhere('event_category_id', $this->category);

        return view('competition.public-draws', [
            'event' => $event, 'published' => $published, 'draw' => $draw?->load(DrawResource::RELATIONS), 'shown' => $draw->event_category_id ?? '',
            'hasResults' => $results->hasStarted($event),
        ])->title(__('Tirages · :title', ['title' => $event->title]));
    }
}
