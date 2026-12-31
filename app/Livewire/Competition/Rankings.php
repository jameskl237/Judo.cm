<?php

namespace App\Livewire\Competition;

use App\Enums\Sex;
use App\Models\WeightCategory;
use App\Services\Competition\MedalTableService;
use App\Services\Competition\RankingService;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Classements publics : athlètes par points (ATH-05), clubs et régions par médailles (ATH-07). */
class Rankings extends Component
{
    public const VIEWS = ['athletes', 'clubs', 'regions'];

    /** Toutes les saisons ensemble. */
    public const ALL = 'toutes';

    private const PAGE = 50;

    #[Url(as: 'vue')]
    public string $view = 'athletes';

    #[Url(as: 'saison')]
    public string $season = '';

    /** Vide : dames et hommes ensemble. */
    #[Url(as: 'sexe')]
    public string $sex = '';

    /** Vide : toutes catégories confondues. */
    #[Url(as: 'categorie')]
    public string $category = '';

    #[Locked]
    public int $shown = self::PAGE;

    public function show(string $view): void
    {
        $this->view = $view;
    }

    /** Dames, hommes ou tous : repart de toutes les catégories. */
    public function filter(string $sex): void
    {
        $this->sex = $sex;
        $this->reset('category', 'shown');
    }

    public function updatedCategory(): void
    {
        $this->reset('shown');
    }

    public function more(): void
    {
        $this->shown += self::PAGE;
    }

    public function render(RankingService $ranking, MedalTableService $medals, SettingsService $settings): View
    {
        // Un membre connecté garde le menu de son espace.
        $layout = auth()->check() ? 'layouts.app' : 'layouts.public';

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
            ])->layout($layout)->title($this->view === 'clubs' ? __('Classement des clubs') : __('Classement des régions'));
        }

        $sex = Sex::tryFrom($this->sex);
        $this->sex = (string) $sex?->value;
        $categories = $ranking->categories()->when($sex, fn ($categories) => $categories->where('sex', $sex));

        if (! $categories->contains('id', $this->category)) {
            $this->category = '';
        }

        $rows = $this->category === '' ? $ranking->national($sex) : $ranking->table($this->category);

        return view('competition.rankings', [
            'categories' => $categories->groupBy(fn (WeightCategory $category): string => __($category->ageCategory->name).' · '.$category->sex->label()),
            'rows' => $rows->take($this->shown),
            'remaining' => max(0, $rows->count() - $this->shown),
            'heading' => $heading = self::heading($sex),
        ])->layout($layout)->title($heading);
    }

    public static function heading(?Sex $sex): string
    {
        return match ($sex) {
            Sex::Female => __('Classement national des dames'),
            Sex::Male => __('Classement national des hommes'),
            null => __('Classement national'),
        };
    }
}
