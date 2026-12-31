<?php

namespace App\Livewire\Federation;

use App\Enums\ReferenceList;
use App\Livewire\SuggestsSearch;
use App\Models\Club;
use App\Services\Federation\ClubService;
use App\Services\Federation\CsvExport;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Title('Clubs')]
class Clubs extends Component
{
    use SuggestsSearch;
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
        session()->flash('status', $active ? __('Club réactivé.') : __('Club désactivé.'));
    }

    public function export(): StreamedResponse
    {
        $rows = $this->filtered()->lazy()->map(fn (Club $club): array => [
            $club->name, $club->acronym, $club->city, $club->region->name, $club->manager?->full_name, $club->manager?->phone,
            $club->current_licences_count, $club->active ? __('Actif') : __('Désactivé'),
        ]);

        return CsvExport::download('clubs', [__('Club'), __('Sigle'), __('Ville'), __('Région'), __('Responsable'), __('Téléphone'), __('Licenciés'), __('Statut')], $rows);
    }

    /** @return Builder<Club> */
    private function filtered(): Builder
    {
        $this->authorize('manage-clubs');

        return Club::with(['region', 'manager'])->withCount('currentLicences')
            ->search($this->search)
            ->when($this->region !== '', fn ($query) => $query->where('region_id', $this->region))
            ->when($this->status !== '', fn ($query) => $query->where('active', $this->status === 'actif'))
            ->orderBy('name');
    }

    public function render(SettingsService $settings): View
    {
        $this->authorize('manage-clubs');

        return view('federation.clubs', [
            'suggestions' => $this->suggestions(),
            'clubs' => $this->filtered()
                ->paginate(20),
            'activeCount' => Club::where('active', true)->count(),
            'regions' => $settings->entries(ReferenceList::Regions),
            'selected' => $this->selectedId ? Club::with(['region', 'manager'])->withCount(['athletes', 'currentLicences'])->find($this->selectedId) : null,
        ]);
    }

    protected function suggest(string $term): iterable
    {
        return $this->filtered()->limit(8)->get()->map(fn (Club $club): array => ['label' => $club->name, 'hint' => $club->city.' · '.$club->region->name]);
    }
}
