<?php

namespace App\Http\Controllers;

use App\Enums\Sex;
use App\Livewire\Competition\Rankings;
use App\Models\Event;
use App\Models\WeightCategory;
use App\Services\Competition\MedalTableService;
use App\Services\Competition\RankingService;
use App\Services\Federation\SettingsService;
use App\Services\Identity\QrCode;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Listes du classement national à l'en-tête de la fédération, pour les comptes connectés. Mêmes filtres que la page « Classement ». */
class RankingPrintController extends Controller
{
    /** Lignes d'une page A4. */
    private const ROWS = 30;

    public function __invoke(Request $request, RankingService $ranking, MedalTableService $medals, SettingsService $settings): View
    {
        $input = $request->validate([
            'vue' => ['nullable', Rule::in(Rankings::VIEWS)], 'sexe' => ['nullable', Rule::enum(Sex::class)],
            'categorie' => ['nullable', 'string', 'max:26'], 'saison' => ['nullable', 'string', 'max:26'],
        ]);
        $view = $input['vue'] ?? 'athletes';
        $sheet = $view === 'athletes'
            ? $this->athletes($ranking, $request->enum('sexe', Sex::class), $input['categorie'] ?? null)
            : $this->delegations($medals, $settings, $view === 'clubs', $input['saison'] ?? null);
        abort_if($sheet['rows']->isEmpty(), 404);

        return view('competition.rankings-print', [
            ...$sheet, 'view' => $view, 'pages' => $sheet['rows']->chunk(self::ROWS),
            'qrCode' => QrCode::svg(route('rankings', array_filter($input))),
        ]);
    }

    /** @return array<string, mixed> */
    private function athletes(RankingService $ranking, ?Sex $sex, ?string $categoryId): array
    {
        $category = $categoryId === null ? null : $ranking->categories()->firstWhere('id', $categoryId) ?? abort(404);
        $day = __('Situation au :date', ['date' => CarbonImmutable::parse(Event::today())->format(__('d/m/Y'))]);

        return [
            'rows' => $category ? $ranking->table($category->id) : $ranking->national($sex),
            'heading' => $category ? __('Classement national') : Rankings::heading($sex),
            'detail' => ($category ? $this->name($category) : __('Toutes catégories confondues')).' · '.$day,
            'badge' => $category->label ?? match ($sex) {
                Sex::Female => __('Dames'),
                Sex::Male => __('Hommes'),
                null => __('Général'),
            },
            'caption' => $category ? __($category->ageCategory->name).' · '.$category->sex->label() : __('Athlètes'),
        ];
    }

    private function name(WeightCategory $category): string
    {
        return __($category->ageCategory->name).' · '.$category->sex->label().' '.$category->label;
    }

    /** @return array<string, mixed> */
    private function delegations(MedalTableService $medals, SettingsService $settings, bool $clubs, ?string $seasonId): array
    {
        $season = match ($seasonId) {
            Rankings::ALL => null,
            null => $settings->currentSeason(),
            default => $medals->seasons()->firstWhere('id', $seasonId) ?? abort(404),
        };

        return [
            'rows' => $medals->table($season, $clubs),
            'heading' => $clubs ? __('Classement des clubs') : __('Classement des régions'),
            'detail' => $season ? __('Saison').' '.$season->name : __('Toutes les saisons'),
            'badge' => __('Médailles'),
            'caption' => $clubs ? __('Clubs') : __('Régions'),
        ];
    }
}
