<?php

namespace App\Livewire\Athletes;

use App\Enums\TransferStatus;
use App\Models\Transfer;
use App\Services\Athletes\TransferService;
use App\Services\Identity\AccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Transferts')]
class Transfers extends Component
{
    use WithPagination;

    #[Url(as: 'statut')]
    public string $status = '';

    #[Url(as: 'transfert')]
    public ?string $selectedId = null;

    public string $reason = '';

    public function filter(string $status): void
    {
        $this->status = $status;
        $this->resetPage();
    }

    public function select(string $id): void
    {
        $this->selectedId = $id;
        $this->reset('reason');
        $this->resetErrorBag();
    }

    public function approve(TransferService $transfers): void
    {
        $this->resetErrorBag();
        $transfers->approve(Auth::user(), $this->selected($transfers));
        session()->flash('status', "Transfert validé : l'athlète et sa licence en cours ont changé de club.");
    }

    public function refuse(TransferService $transfers): void
    {
        $this->resetErrorBag();
        $transfers->refuse(Auth::user(), $this->selected($transfers), $this->reason);
        $this->reset('reason');
        session()->flash('status', 'Transfert refusé.');
    }

    public function render(TransferService $transfers, AccessService $access): View
    {
        $this->authorize('manage-athletes');
        $actor = Auth::user();
        $relations = ['athlete.weightCategory', 'athlete.currentLicence.season', 'fromClub.region', 'toClub.region'];
        $status = TransferStatus::tryFrom($this->status);

        return view('athletes.transfers', [
            'transfers' => $transfers->visibleTo($actor)->with($relations)
                ->when($status, fn ($query) => $query->where('status', $status))
                ->latest()->latest('id')->paginate(20),
            'counts' => collect(TransferStatus::cases())
                ->mapWithKeys(fn (TransferStatus $s) => [$s->value => $transfers->visibleTo($actor)->where('status', $s)->count()]),
            'selected' => $this->selectedId ? $transfers->visibleTo($actor)->with($relations)->find($this->selectedId) : null,
            'canDecide' => $access->canDecideTransfers($actor),
        ]);
    }

    private function selected(TransferService $transfers): Transfer
    {
        return $transfers->visibleTo(Auth::user())->findOrFail($this->selectedId);
    }
}
