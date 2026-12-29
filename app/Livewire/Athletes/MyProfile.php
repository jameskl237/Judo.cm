<?php

namespace App\Livewire\Athletes;

use App\Models\Athlete;
use App\Services\Athletes\AthleteService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** L'athlète consulte sa fiche et change sa photo ; le reste appartient au club et à la fédération. */
#[Title('Ma fiche')]
class MyProfile extends Component
{
    use WithFileUploads;

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public function save(AthleteService $service): void
    {
        $this->resetErrorBag();
        $service->updatePhoto(Auth::user(), $this->athlete(), $this->photo);
        $this->reset('photo');
        session()->flash('status', __('Photo enregistrée.'));
    }

    public function render(AthleteService $service): View
    {
        $this->authorize('own-athlete');
        $athlete = $this->athlete()->load(['club.region', 'grade', 'weightCategory']);

        return view('athletes.my-profile', ['athlete' => $athlete, 'ageCategory' => $service->ageCategory($athlete)]);
    }

    private function athlete(): Athlete
    {
        return Athlete::where('user_id', Auth::id())->firstOrFail();
    }
}
