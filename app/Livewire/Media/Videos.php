<?php

namespace App\Livewire\Media;

use App\Livewire\SuggestsSearch;
use App\Models\Athlete;
use App\Services\Media\ContestVideoService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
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
    use SuggestsSearch;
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

    /** Les vidéos retirées, pour la fédération. */
    #[Url(as: 'retirees')]
    public bool $withdrawn = false;

    public function updated(string $property): void
    {
        $this->resetPage();

        if ($property === 'event') {
            $this->category = '';
        }
    }

    public function render(ContestVideoService $videos): View
    {
        $this->withdrawn = $this->withdrawn && Gate::allows('withdraw-videos');
        $search = fn (array $filters = []): Builder => $this->withdrawn ? $videos->withdrawn(Auth::user(), $filters) : $videos->published($filters);
        $events = $videos->events($search());
        $event = $events->firstWhere('id', $this->event);
        $filters = ['athlete' => $this->athlete ?: null, 'event' => $this->event ?: null, 'category' => $this->category ?: null, 'q' => $this->search];

        return view('media.videos', [
            'suggestions' => $this->suggestions(),
            'videos' => $search($filters)->paginate(12),
            'events' => $events,
            'categories' => $event?->categories()->whereIn('id', $search(['event' => $event->id])->get()->pluck('contest.draw.event_category_id'))->get() ?? collect(),
            'judoka' => $this->athlete !== '' ? Athlete::find($this->athlete) : null,
        ]);
    }

    protected function suggest(string $term): iterable
    {
        $videos = app(ContestVideoService::class);
        $filters = ['event' => $this->event ?: null, 'category' => $this->category ?: null, 'q' => $term];

        return $videos->athletes($this->withdrawn ? $videos->withdrawn(Auth::user(), $filters) : $videos->published($filters))
            ->with('club')->search($term)->orderBy('last_name')->orderBy('first_name')->limit(8)->get()
            ->map(fn (Athlete $athlete): array => ['label' => $athlete->full_name, 'hint' => $athlete->club->name]);
    }
}
