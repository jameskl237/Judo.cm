<?php

namespace App\Livewire\Athletes;

use App\Models\Athlete;
use App\Models\Club;
use App\Services\Athletes\TransferService;
use App\Services\Identity\AccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Transférer un athlète')]
class TransferForm extends Component
{
    #[Locked]
    public string $athleteId;

    public string $to_club_id = '';

    public function mount(Athlete $athlete): void
    {
        $this->athleteId = $athlete->id;
    }

    public function submit(TransferService $transfers): void
    {
        $this->resetErrorBag();
        $transfer = $transfers->request(Auth::user(), Athlete::findOrFail($this->athleteId), $this->to_club_id);
        session()->flash('status', __('Demande envoyée au club d\'arrivée. La fédération décidera après son accord.'));
        $this->redirectRoute('athletes.transfers', ['transfert' => $transfer->id]);
    }

    public function render(AccessService $access): View
    {
        $athlete = Athlete::with(['club', 'currentLicence.season'])->findOrFail($this->athleteId);
        abort_unless($access->canManageAthletes(Auth::user(), $athlete->club_id), 403);

        return view('athletes.transfer-form', [
            'athlete' => $athlete,
            'clubs' => Club::where('active', true)->whereKeyNot($athlete->club_id)->orderBy('name')->get(),
        ]);
    }
}
