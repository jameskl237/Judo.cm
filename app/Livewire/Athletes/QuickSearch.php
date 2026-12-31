<?php

namespace App\Livewire\Athletes;

use App\Livewire\SuggestsSearch;
use App\Models\Athlete;
use App\Services\Athletes\AthleteService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Recherche d'un athlète depuis l'en-tête ; elle ouvre la liste des athlètes. */
class QuickSearch extends Component
{
    use SuggestsSearch;

    public string $search = '';

    public function render(): View
    {
        $this->authorize('manage-athletes');

        return view('athletes.quick-search', ['suggestions' => $this->suggestions()]);
    }

    protected function suggest(string $term): iterable
    {
        return app(AthleteService::class)->managedBy(Auth::user())->with('club')->search($term)
            ->orderBy('last_name')->orderBy('first_name')->limit(8)->get()
            ->map(fn (Athlete $athlete): array => ['label' => $athlete->full_name, 'hint' => $athlete->club->name]);
    }
}
