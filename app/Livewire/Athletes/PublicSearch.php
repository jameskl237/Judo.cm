<?php

namespace App\Livewire\Athletes;

use App\Models\Athlete;
use App\Services\Athletes\AthleteService;
use Illuminate\Contracts\View\View;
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
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(AthleteService $service): View
    {
        return view('athletes.public-search', [
            'athletes' => Athlete::with(['club.region', 'grade', 'weightCategory'])->search($this->search)
                ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(20),
            'ageCategory' => $service->ageCategory(...),
        ]);
    }
}
