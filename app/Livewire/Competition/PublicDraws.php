<?php

namespace App\Livewire\Competition;

use App\Http\Resources\DrawResource;
use App\Models\Event;
use App\Services\Competition\DrawService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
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

    public function render(DrawService $draws): View
    {
        $event = Event::public()->findOrFail($this->eventId);
        $published = $draws->public($event)->with('category')->get()->sortBy('category.position');
        // Une catégorie dont le tirage vient d'être retiré n'en montre pas une autre à sa place.
        $draw = $this->category === '' ? $published->first() : $published->firstWhere('event_category_id', $this->category);

        return view('competition.public-draws', [
            'event' => $event, 'published' => $published, 'draw' => $draw?->load(DrawResource::RELATIONS), 'shown' => $draw->event_category_id ?? '',
        ])->title(__('Tirages · :title', ['title' => $event->title]));
    }
}
