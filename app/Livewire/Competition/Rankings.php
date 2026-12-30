<?php

namespace App\Livewire\Competition;

use App\Models\WeightCategory;
use App\Services\Competition\MedalTableService;
use App\Services\Competition\RankingService;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Classements publics : athlètes par points (ATH-05), clubs et régions par médailles (ATH-07). */
#[Layout('layouts.public')]
class Rankings extends Component
{
    public const VIEWS = ['athletes', 'clubs', 'regions'];

    /** Toutes les saisons ensemble. */
    public const ALL = 'toutes';

    #[Url(as: 'vue')]
    public string $view = 'athletes';

    #[Url(as: 'saison')]
    public string $season = '';

    #[Url(as: 'categorie')]
    public string $category = '';

    public function show(string $view): void
    {
        $this->view = $view;
    }

    public function render(RankingService $ranking, MedalTableService $medals, SettingsService $settings): View
    {
        if (! in_array($this->view, self::VIEWS, true)) {
            $this->view = 'athletes';
        }

        if ($this->view !== 'athletes') {
            $seasons = $medals->seasons();

            if ($this->season !== self::ALL && ! $seasons->contains('id', $this->season)) {
                $this->season = (string) ($settings->currentSeason()->id ?? $seasons->first()->id ?? self::ALL);
            }

            return view('competition.rankings', [
                'seasons' => $seasons, 'delegations' => $medals->table($seasons->firstWhere('id', $this->season), $this->view === 'clubs'),
            ])->title($this->view === 'clubs' ? __('Classement des clubs') : __('Classement des régions'));
        }

        $categories = $ranking->categories();

        if (! $categories->contains('id', $this->category)) {
            $this->category = (string) $ranking->defaultCategory();
        }

        return view('competition.rankings', [
            'categories' => $categories->groupBy(fn (WeightCategory $category): string => __($category->ageCategory->name).' · '.$category->sex->label()),
            'rows' => $this->category === '' ? collect() : $ranking->table($this->category),
        ])->title(__('Classement national'));
    }
}
