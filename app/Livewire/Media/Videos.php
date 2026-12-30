<?php

namespace App\Livewire\Media;

use App\Models\Athlete;
use App\Services\Media\ContestVideoService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Vidéos de combats d'un athlète, d'une compétition ou d'une catégorie (VID-07), ouvertes à tous. */
#[Layout('layouts.public')]
#[Title('Vidéos des combats')]
class Videos extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'competition')]
    public string $event = '';

    #[Url(as: 'categorie')]
    public string $category = '';

    /** Depuis la fiche d'un athlète. */
    #[Url]
    public string $athlete = '';

    public function updated(string $property): void
    {
        $this->resetPage();

        if ($property === 'event') {
            $this->category = '';
        }
    }

    public function render(ContestVideoService $videos): View
    {
        $events = $videos->events();
        $event = $events->firstWhere('id', $this->event);
        $filters = ['athlete' => $this->athlete ?: null, 'event' => $this->event ?: null, 'category' => $this->category ?: null, 'q' => $this->search];

        return view('media.videos', [
            'videos' => $videos->published($filters)->paginate(12),
            'events' => $events,
            'categories' => $event?->categories()->whereIn('id', $videos->published(['event' => $event->id])->get()->pluck('contest.draw.event_category_id'))->get() ?? collect(),
            'judoka' => $this->athlete !== '' ? Athlete::find($this->athlete) : null,
        ]);
    }
}
