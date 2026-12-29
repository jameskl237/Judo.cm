<?php

namespace App\Livewire\Federation;

use App\Enums\ReferenceList;
use App\Models\Club;
use App\Services\Federation\ClubService;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class ClubForm extends Component
{
    use WithFileUploads;

    private const FIELDS = ['name', 'acronym', 'city', 'region_id', 'address', 'founded_on', 'dojo', 'tatami_count'];

    #[Locked]
    public ?string $clubId = null;

    public string $name = '';

    public string $acronym = '';

    public string $city = '';

    public string $region_id = '';

    public string $address = '';

    public string $founded_on = '';

    public string $dojo = '';

    public string $tatami_count = '';

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    /** @var array{last_name: string, first_name: string, email: string, phone: string} */
    public array $manager = ['last_name' => '', 'first_name' => '', 'email' => '', 'phone' => ''];

    public function mount(?Club $club = null): void
    {
        if ($club?->exists) {
            $this->clubId = $club->id;
            $this->fill(array_map(strval(...), [
                ...$club->only(self::FIELDS), 'founded_on' => $club->founded_on?->toDateString(),
            ]));
        }
    }

    public function submit(ClubService $clubs): void
    {
        $this->resetErrorBag();
        $input = $this->only(self::FIELDS);
        $manager = array_filter($this->manager) ? $this->manager : null;

        $club = $this->clubId
            ? $clubs->update(Auth::user(), Club::findOrFail($this->clubId), $input, $manager, $this->logo)
            : $clubs->create(Auth::user(), $input, $manager, $this->logo);

        session()->flash('status', $this->clubId ? __('Club enregistré.') : __('Club « :club » créé.', ['club' => $club->name]));
        $this->redirectRoute('clubs', ['club' => $club->id]);
    }

    public function render(SettingsService $settings): View
    {
        $this->authorize('manage-clubs');
        $club = $this->clubId ? Club::with('manager')->findOrFail($this->clubId) : null;

        return view('federation.club-form', [
            'club' => $club,
            'regions' => $settings->entries(ReferenceList::Regions)
                ->filter(fn ($region) => $region->active || $region->id === $club?->region_id),
        ])->title($club ? __('Modifier le club') : __('Nouveau club'));
    }
}
