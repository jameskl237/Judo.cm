<?php

namespace App\Livewire\Athletes;

use App\Enums\ReferenceList;
use App\Enums\TransferStatus;
use App\Livewire\SuggestsSearch;
use App\Models\Athlete;
use App\Services\Athletes\AthleteService;
use App\Services\Athletes\TransferService;
use App\Services\Federation\SettingsService;
use App\Services\Identity\AccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Athlètes')]
class Athletes extends Component
{
    use SuggestsSearch;
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $region = '';

    #[Url(as: 'athlete')]
    public ?string $selectedId = null;

    public string $account_email = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'region'], true)) {
            $this->resetPage();
        }
    }

    public function select(string $id): void
    {
        $this->selectedId = $id;
        $this->reset('account_email');
        $this->resetErrorBag();
    }

    public function linkAccount(AthleteService $service): void
    {
        $this->resetErrorBag();
        $service->linkAccount(Auth::user(), Athlete::findOrFail($this->selectedId), $this->account_email);
        session()->flash('status', trim($this->account_email) === '' ? __('Compte détaché de la fiche.') : __('Compte lié à la fiche.'));
        $this->reset('account_email');
    }

    public function render(AthleteService $service, SettingsService $settings, AccessService $access, TransferService $transfers): View
    {
        $this->authorize('manage-athletes');
        $actor = Auth::user();
        $relations = ['club.region', 'grade', 'weightCategory', 'currentLicence.season', 'pendingTransfer.toClub', 'user'];
        $athletes = $service->managedBy($actor)->with($relations)
            ->search($this->search)
            ->when($this->region !== '', fn ($query) => $query->whereRelation('club', 'region_id', $this->region))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(20);
        $selected = $this->selectedId ? $service->managedBy($actor)->with($relations)->find($this->selectedId) : null;

        return view('athletes.athletes', [
            'suggestions' => $this->suggestions(),
            'athletes' => $athletes,
            'selected' => $selected,
            'ageCategory' => $service->ageCategory(...),
            'pendingTransfers' => $transfers->visibleTo($actor)->whereIn('status', TransferStatus::OPEN)->count(),
            'total' => $service->managedBy($actor)->count(),
            'regions' => $access->athleteClubIds($actor) === null ? $settings->entries(ReferenceList::Regions) : null,
        ]);
    }

    protected function suggest(string $term): iterable
    {
        return app(AthleteService::class)->managedBy(Auth::user())->with('club')->search($term)
            ->when($this->region !== '', fn ($query) => $query->whereRelation('club', 'region_id', $this->region))
            ->orderBy('last_name')->orderBy('first_name')->limit(8)->get()
            ->map(fn (Athlete $athlete): array => ['label' => $athlete->full_name, 'hint' => $athlete->club->name]);
    }
}
