<?php

namespace App\Livewire\Athletes;

use App\Enums\ReferenceList;
use App\Enums\Sex;
use App\Models\Athlete;
use App\Models\Club;
use App\Services\Athletes\AthleteService;
use App\Services\Federation\SettingsService;
use App\Services\Identity\AccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class AthleteForm extends Component
{
    use WithFileUploads;

    private const FIELDS = ['last_name', 'first_name', 'birth_date', 'sex', 'grade_id', 'weight_category_id', 'guardian_name'];

    #[Locked]
    public ?string $athleteId = null;

    public string $club_id = '';

    public string $last_name = '';

    public string $first_name = '';

    public string $birth_date = '';

    public string $sex = '';

    public string $grade_id = '';

    public string $weight_category_id = '';

    public string $guardian_name = '';

    public bool $consent = false;

    public bool $guardian_consent = false;

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public function mount(AccessService $access, ?Athlete $athlete = null): void
    {
        if ($athlete?->exists) {
            abort_unless($access->canManageAthletes(Auth::user(), $athlete->club_id), 403);
            $this->athleteId = $athlete->id;
            $this->fill(array_map(strval(...), [
                ...$athlete->only(self::FIELDS), 'birth_date' => $athlete->birth_date->toDateString(), 'sex' => $athlete->sex->value,
            ]));

            return;
        }

        $clubIds = $access->athleteClubIds(Auth::user());
        $this->club_id = $clubIds !== null && count($clubIds) === 1 ? $clubIds[0] : '';
    }

    public function submit(AthleteService $service): void
    {
        $this->resetErrorBag();
        $input = $this->only([...self::FIELDS, 'consent', 'guardian_consent']);

        if ($this->athleteId) {
            $athlete = $service->update(Auth::user(), Athlete::findOrFail($this->athleteId), $input, $this->photo);
        } else {
            $club = Club::find($this->club_id) ?? throw ValidationException::withMessages(['club_id' => __('Choisissez un club.')]);
            $athlete = $service->create(Auth::user(), $club, $input, $this->photo);
        }

        session()->flash('status', $this->athleteId ? __('Fiche enregistrée.') : __('Fiche de :full_name créée.', ['full_name' => $athlete->full_name]));
        $this->redirectRoute('athletes', ['athlete' => $athlete->id]);
    }

    public function render(AthleteService $service, SettingsService $settings, AccessService $access): View
    {
        $this->authorize('manage-athletes');
        $athlete = $this->athleteId ? Athlete::with('club')->findOrFail($this->athleteId) : null;
        $clubIds = $access->athleteClubIds(Auth::user());

        // Le poids et l'accord parental dépendent de la date et du sexe en cours de saisie.
        $validDate = \DateTime::createFromFormat('!Y-m-d', $this->birth_date) !== false;
        $person = $validDate ? new Athlete(['birth_date' => $this->birth_date]) : null;
        $sex = Sex::tryFrom($this->sex);

        return view('athletes.athlete-form', [
            'athlete' => $athlete,
            'clubs' => $athlete ? null : Club::where('active', true)
                ->when($clubIds !== null, fn ($query) => $query->whereIn('id', $clubIds))->orderBy('name')->get(),
            'grades' => $settings->entries(ReferenceList::Grades)
                ->filter(fn ($grade) => $grade->active || $grade->id === $athlete?->grade_id),
            'weights' => $person && $sex ? $service->weightCategories($person->birth_date, $sex) : null,
            'minor' => $person?->isMinor() ?? false,
        ])->title($athlete ? __('Modifier un athlète') : __('Nouvel athlète'));
    }
}
