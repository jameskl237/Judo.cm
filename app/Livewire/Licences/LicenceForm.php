<?php

namespace App\Livewire\Licences;

use App\Enums\LicenceFunction;
use App\Models\Athlete;
use App\Models\Club;
use App\Services\Federation\LicenceService;
use App\Services\Federation\SettingsService;
use App\Services\Identity\AccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Nouvelle licence')]
class LicenceForm extends Component
{
    public string $function = 'athlete';

    public string $club_id = '';

    #[Url(as: 'athlete')]
    public string $athlete_id = '';

    public string $email = '';

    public function mount(AccessService $access): void
    {
        $clubIds = $access->licenceClubIds(Auth::user());
        $this->club_id = $clubIds !== null && count($clubIds) === 1
            ? $clubIds[0] : (string) Athlete::whereKey($this->athlete_id)->value('club_id');
    }

    public function updatedClubId(): void
    {
        $this->athlete_id = '';
    }

    public function submit(LicenceService $licences): void
    {
        $this->resetErrorBag();
        $licence = $licences->request(Auth::user(), $this->only(['function', 'club_id', 'athlete_id', 'email']));
        session()->flash('status', __('Demande enregistrée.'));
        $this->redirectRoute('licences', ['licence' => $licence->id]);
    }

    public function render(AccessService $access, SettingsService $settings): View
    {
        $this->authorize('manage-licences');
        $clubIds = $access->licenceClubIds(Auth::user());
        $season = $settings->currentSeason();
        $clubs = Club::where('active', true)
            ->when($clubIds !== null, fn ($query) => $query->whereIn('id', $clubIds))->orderBy('name')->get();

        return view('licences.licence-form', [
            'season' => $season,
            'clubs' => $clubs,
            'functions' => LicenceFunction::cases(),
            // Seulement un club autorisé, et les athlètes sans demande cette saison.
            'athletes' => $season && $clubs->contains('id', $this->club_id)
                ? Athlete::where('club_id', $this->club_id)
                    ->whereDoesntHave('licences', fn ($query) => $query->where('season_id', $season->id))
                    ->orderBy('last_name')->orderBy('first_name')->get()
                : collect(),
        ]);
    }
}
