<?php

namespace App\Livewire\Athletes;

use App\Models\Athlete;
use App\Services\Athletes\AthleteService;
use App\Services\Competition\AthleteHistoryService;
use App\Services\Competition\RankingService;
use App\Services\Media\ContestVideoService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Fiche publique (ATH-03), avec le palmarès et les derniers combats (ATH-04) : ni date de naissance, ni tuteur, ni photo d'un mineur. */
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

    public function render(AthleteService $service, AthleteHistoryService $history, RankingService $ranking, ContestVideoService $videos): View
    {
        $athlete = Athlete::with(['club.region', 'grade', 'weightCategory'])->findOrFail($this->athleteId);

        $competitions = $history->competitions($athlete);

        return view('athletes.public-profile', [
            'athlete' => $athlete, 'ageCategory' => $service->ageCategory($athlete),
            'competitions' => $competitions, 'medals' => AthleteHistoryService::medals($competitions), 'contests' => $history->contests($athlete), 'statistics' => $history->statistics($athlete), 'rankings' => $ranking->of($athlete),
            'hasVideos' => $videos->published(['athlete' => $athlete->id])->exists(),
        ])
            ->title($athlete->full_name);
    }
}
