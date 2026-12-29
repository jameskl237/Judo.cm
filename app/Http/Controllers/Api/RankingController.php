<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WeightCategory;
use App\Services\Competition\RankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /rankings?categorie=… (ATH-05). Sans catégorie, la première qui a des résultats. */
class RankingController extends Controller
{
    public function __invoke(Request $request, RankingService $ranking): JsonResponse
    {
        $request->validate(['categorie' => ['nullable', 'string', 'max:26']]);
        $categories = $ranking->categories();
        $id = $request->query('categorie') ?? $ranking->defaultCategory();
        abort_unless($id === null || $categories->contains('id', $id), 404);

        return response()->json(['data' => [
            'category' => $id,
            'categories' => $categories->map(fn (WeightCategory $category): array => ['id' => $category->id, 'age' => $category->ageCategory->name, 'sex' => $category->sex->value, 'label' => $category->label])->all(),
            'athletes' => $id === null ? [] : $ranking->table($id)->map(fn (array $row): array => [
                'rank' => $row['rank'], 'points' => $row['points'], 'athlete' => ['id' => $row['athlete']->id, 'name' => $row['athlete']->full_name],
                'club' => $row['athlete']->club->only(['id', 'name']), 'region' => $row['athlete']->club->region->code,
                'medals' => ['gold' => $row['medals'][1], 'silver' => $row['medals'][2], 'bronze' => $row['medals'][3]],
                'results' => array_map(fn (array $result): array => ['event' => $result['event']->only(['id', 'title']), 'place' => $result['place'], 'points' => $result['points']], $row['results']),
            ])->all(),
        ]]);
    }
}
