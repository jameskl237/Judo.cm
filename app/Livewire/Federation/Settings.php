<?php

namespace App\Livewire\Federation;

use App\Enums\FeeType;
use App\Enums\ReferenceList;
use App\Models\AgeCategory;
use App\Models\Event;
use App\Models\Season;
use App\Services\Competition\ContestRulesService;
use App\Services\Competition\RankingService;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Paramètres')]
class Settings extends Component
{
    /** Section des règles de combat (CMP-16). */
    public const RULES = 'regles-combat';

    #[Locked]
    public string $section = 'saisons';

    #[Locked]
    public string $seasonId = '';

    public string $starts_on = '';

    public string $ends_on = '';

    /** @var array<string, array{amount: int|string, active: bool}> */
    public array $fees = [];

    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    /** @var array<string, array<string, int|string|null>> par catégorie d'âge */
    public array $rules = [];

    /** @var array<string, string|null> compétition => niveau (ATH-06) */
    public array $levels = [];

    public function mount(SettingsService $settings, RankingService $ranking, string $section = 'saisons'): void
    {
        abort_unless(in_array($section, ['saisons', self::RULES], true) || ReferenceList::tryFrom($section), 404);
        $this->section = $section;

        if ($list = ReferenceList::tryFrom($section)) {
            $this->loadRows($settings, $list);
            $this->levels = $list === ReferenceList::CompetitionLevels ? $ranking->competitions()->mapWithKeys(fn (Event $event): array => [$event->id => (string) $event->competition_level_id])->all() : [];
        } elseif ($section === self::RULES) {
            $this->loadRules();
        } elseif ($season = $settings->currentSeason() ?? Season::orderByDesc('starts_on')->first()) {
            $this->selectSeason($season->id);
        }
    }

    public function selectSeason(string $id): void
    {
        $this->authorize('view-settings');
        $season = Season::with('fees')->findOrFail($id);
        $this->resetErrorBag();
        $this->seasonId = $season->id;
        $this->starts_on = $season->starts_on->toDateString();
        $this->ends_on = $season->ends_on->toDateString();
        $this->fees = [];

        foreach (FeeType::cases() as $type) {
            $fee = $season->fees->firstWhere('type', $type);
            $this->fees[$type->value] = ['amount' => $fee->amount ?? 0, 'active' => $fee->active ?? false];
        }
    }

    public function prepareNextSeason(SettingsService $settings): void
    {
        $season = $settings->prepareNextSeason(Auth::user());
        $this->selectSeason($season->id);
        session()->flash('status', __('Saison :season préparée avec les tarifs de la précédente.', ['season' => $season->name]));
    }

    public function saveSeason(SettingsService $settings): void
    {
        $this->resetErrorBag();
        $settings->updateSeason(Auth::user(), Season::findOrFail($this->seasonId), $this->only(['starts_on', 'ends_on']));
        session()->flash('status', __('Dates de la saison enregistrées.'));
    }

    public function saveFees(SettingsService $settings): void
    {
        $this->resetErrorBag();
        $settings->updateFees(Auth::user(), Season::findOrFail($this->seasonId), $this->fees);
        session()->flash('status', __('Tarifs enregistrés.'));
    }

    public function addRow(): void
    {
        $list = ReferenceList::from($this->section);
        $defaults = ['sex' => 'M', 'ranked' => false, 'is_over' => false];
        $this->rows[] = [
            'id' => null,
            ...array_map(fn (string $column) => $defaults[$column] ?? '', array_combine($columns = array_keys($list->rules()), $columns)),
            'active' => true,
        ];
    }

    public function removeRow(int $index): void
    {
        if (array_key_exists($index, $this->rows) && ! $this->rows[$index]['id']) {
            unset($this->rows[$index]);
            $this->rows = array_values($this->rows);
            $this->resetErrorBag();
        }
    }

    public function saveRows(SettingsService $settings): void
    {
        $this->resetErrorBag();
        $list = ReferenceList::from($this->section);
        $settings->saveEntries(Auth::user(), $list, $this->rows);
        $this->loadRows($settings, $list);
        session()->flash('status', __(':list : changements enregistrés.', ['list' => $list->label()]));
    }

    public function saveRules(ContestRulesService $contestRules): void
    {
        $this->resetErrorBag();
        $contestRules->save(Auth::user(), $this->rules);
        $this->loadRules();
        session()->flash('status', __('Règles de combat enregistrées.'));
    }

    public function saveLevels(RankingService $ranking): void
    {
        $this->resetErrorBag();
        $ranking->assignLevels(Auth::user(), $this->levels);
        session()->flash('status', __('Niveaux enregistrés. Le classement est à jour.'));
    }

    public function render(SettingsService $settings, RankingService $ranking): View
    {
        $this->authorize('view-settings');
        $list = ReferenceList::tryFrom($this->section);

        return view('federation.settings', [
            'list' => $list,
            'columns' => $list ? array_keys($list->rules()) : [],
            'ageCategories' => $list === ReferenceList::WeightCategories ? $settings->entries(ReferenceList::AgeCategories) : collect(),
            'ages' => $this->section === self::RULES ? $this->ages() : collect(),
            'competitions' => $list === ReferenceList::CompetitionLevels ? $ranking->competitions() : collect(),
            'levelOptions' => $list === ReferenceList::CompetitionLevels ? $settings->entries($list) : collect(),
            'defaults' => config('contest'),
            'seasons' => $this->section !== 'saisons' ? collect() : Season::orderByDesc('starts_on')->get(),
            'editable' => Auth::user()->can('manage-settings'),
        ]);
    }

    /** @return Collection<int, AgeCategory> */
    private function ages(): Collection
    {
        return AgeCategory::where('active', true)->orderBy('position')->orderBy('id')->get();
    }

    private function loadRules(): void
    {
        $empty = array_fill_keys(array_keys(ContestRulesService::FIELDS), '');
        $this->rules = $this->ages()->mapWithKeys(fn (AgeCategory $age): array => [$age->id => [...$empty, ...($age->contest_rules ?? [])]])->all();
    }

    private function loadRows(SettingsService $settings, ReferenceList $list): void
    {
        $this->rows = $settings->entries($list)
            ->map(fn ($entry) => array_intersect_key($entry->toArray(), ['id' => 1, 'active' => 1, ...$list->rules()]))
            ->all();
    }
}
