<?php

namespace App\Http\Controllers\Api;

use App\Enums\Sex;
use App\Http\Controllers\Controller;
use App\Models\Season;
use App\Models\WeightCategory;
use App\Services\Competition\MedalTableService;
use App\Services\Competition\RankingService;
use App\Services\Federation\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RankingController extends Controller
{
    /** GET /rankings?categorie=… (ATH-05). Sans catégorie, la première qui a des résultats ; « toutes » pour le classement général, avec sexe=F ou M au choix. */
    public function athletes(Request $request, RankingService $ranking): JsonResponse
    {
        $request->validate(['categorie' => ['nullable', 'string', 'max:26'], 'sexe' => ['nullable', Rule::enum(Sex::class)]]);
        $categories = $ranking->categories();
        $national = $request->query('categorie') === 'toutes';
        $id = $national ? null : $request->query('categorie') ?? $ranking->defaultCategory();
        abort_unless($id === null || $categories->contains('id', $id), 404);

        return response()->json(['data' => [
            'category' => $id,
            'categories' => $categories->map(fn (WeightCategory $category): array => ['id' => $category->id, 'age' => $category->ageCategory->name, 'sex' => $category->sex->value, 'label' => $category->label])->all(),
            'athletes' => ($national ? $ranking->national($request->enum('sexe', Sex::class)) : ($id === null ? collect() : $ranking->table($id)))->map(fn (array $row): array => [
                'rank' => $row['rank'], 'points' => $row['points'], 'athlete' => ['id' => $row['athlete']->id, 'name' => $row['athlete']->full_name],
                'club' => $row['athlete']->club->only(['id', 'name']), 'region' => $row['athlete']->club->region->code,
                'medals' => ['gold' => $row['medals'][1], 'silver' => $row['medals'][2], 'bronze' => $row['medals'][3]],
                'results' => array_map(fn (array $result): array => ['event' => $result['event']->only(['id', 'title']), 'category' => $result['category']->label, 'place' => $result['place'], 'points' => $result['points']], $row['results']),
            ])->all(),
        ]]);
    }

    /** GET /rankings/medals?par=clubs|regions&saison=… (ATH-07). Sans saison, celle en cours ; « toutes » pour les réunir. */
    public function medals(Request $request, MedalTableService $medals, SettingsService $settings): JsonResponse
    {
        $input = $request->validate(['par' => ['required', Rule::in(['clubs', 'regions'])], 'saison' => ['nullable', 'string', 'max:26']]);
        $wanted = $input['saison'] ?? null;
        $season = match ($wanted) {
            'toutes' => null,
            null => $settings->currentSeason(),
            default => $medals->seasons()->firstWhere('id', $wanted) ?? abort(404),
        };

        return response()->json(['data' => [
            'season' => $season?->only(['id', 'name']),
            'seasons' => $medals->seasons()->map(fn (Season $season): array => $season->only(['id', 'name']))->all(),
            'delegations' => $medals->table($season, $input['par'] === 'clubs')->map(fn (array $row): array => [
                'rank' => $row['rank'], 'name' => $row['name'], 'gold' => $row['counts'][1], 'silver' => $row['counts'][2], 'bronze' => $row['counts'][3],
            ])->all(),
        ]]);
    }
}
