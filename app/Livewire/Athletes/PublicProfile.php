<?php

namespace App\Livewire\Athletes;

use App\Models\Athlete;
use App\Services\Athletes\AthleteService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Fiche publique (ATH-03) : ni date de naissance, ni tuteur, ni photo d'un mineur. */
#[Layout('layouts.public')]
class PublicProfile extends Component
{
    // L'identifiant seul : le modèle entier n'a pas à passer par le navigateur.
    #[Locked]
    public string $athleteId;

    public function mount(Athlete $athlete): void
    {
        $this->athleteId = $athlete->id;
    }

    public function render(AthleteService $service): View
    {
        $athlete = Athlete::with(['club.region', 'grade', 'weightCategory'])->findOrFail($this->athleteId);

        return view('athletes.public-profile', ['athlete' => $athlete, 'ageCategory' => $service->ageCategory($athlete)])
            ->title($athlete->full_name);
    }
}
