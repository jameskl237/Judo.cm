<?php

namespace App\Livewire\Athletes;

use App\Livewire\SuggestsSearch;
use App\Models\Athlete;
use App\Models\Club;
use App\Services\Athletes\AthleteService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Recherche publique d'un judoka (ATH-10). */
#[Layout('layouts.public')]
#[Title('Judokas')]
class PublicSearch extends Component
{
    use SuggestsSearch;
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    /** Les judokas d'un club, depuis la recherche. */
    #[Url]
    public string $club = '';

    /** Seulement mes judokas favoris (ATH-09). */
    #[Url(as: 'suivis')]
    public bool $followed = false;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function filter(bool $followed): void
    {
        $this->followed = $followed;
        $this->resetPage();
    }

    public function render(AthleteService $service): View
    {
        $user = Auth::user();

        return view('athletes.public-search', [
            'followedCount' => $user?->followedAthletes()->count() ?? 0,
            'suggestions' => $this->suggestions(),
            'athletes' => Athlete::with(['club.region', 'grade', 'weightCategory'])->search($this->search)
                ->when($this->followed, fn ($query) => $query->whereKey($user?->followedAthletes()->pluck('athletes.id') ?? []))
                ->when($this->club !== '', fn ($query) => $query->where('club_id', $this->club))
                ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(20),
            'clubName' => $this->club !== '' ? Club::find($this->club)?->name : null,
            'ageCategory' => $service->ageCategory(...),
        ]);
    }

    protected function suggest(string $term): iterable
    {
        return Athlete::with('club')->search($term)
            ->when($this->club !== '', fn ($query) => $query->where('club_id', $this->club))
            ->orderBy('last_name')->orderBy('first_name')->limit(8)->get()
            ->map(fn (Athlete $athlete): array => ['label' => $athlete->full_name, 'hint' => $athlete->club->name]);
    }
}
