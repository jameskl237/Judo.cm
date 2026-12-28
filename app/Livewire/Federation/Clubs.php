<?php

namespace App\Livewire\Federation;

use App\Enums\ReferenceList;
use App\Models\Club;
use App\Services\Federation\ClubService;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Clubs')]
class Clubs extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $region = '';

    #[Url(as: 'statut')]
    public string $status = '';

    #[Url(as: 'club')]
    public ?string $selectedId = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'region', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function select(string $id): void
    {
        $this->selectedId = $id;
    }

    public function setActive(bool $active, ClubService $clubs): void
    {
        $clubs->setActive(Auth::user(), Club::findOrFail($this->selectedId), $active);
        session()->flash('status', $active ? 'Club réactivé.' : 'Club désactivé.');
    }

    public function render(SettingsService $settings): View
    {
        $this->authorize('manage-clubs');

        return view('federation.clubs', [
            'clubs' => Club::with(['region', 'manager'])
                ->search($this->search)
                ->when($this->region !== '', fn ($query) => $query->where('region_id', $this->region))
                ->when($this->status !== '', fn ($query) => $query->where('active', $this->status === 'actif'))
                ->orderBy('name')
                ->paginate(20),
            'activeCount' => Club::where('active', true)->count(),
            'regions' => $settings->entries(ReferenceList::Regions),
            'selected' => $this->selectedId ? Club::with(['region', 'manager'])->find($this->selectedId) : null,
        ]);
    }
}
