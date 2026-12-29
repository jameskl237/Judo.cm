<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventType;
use App\Http\Controllers\Controller;
use App\Models\Contest;
use App\Models\Event;
use App\Services\Competition\DeskService;
use App\Services\Competition\ResultsService;
use Illuminate\Http\JsonResponse;

/** Public : résultats et podiums (CMP-20). */
class ResultsController extends Controller
{
    /** live : combats en cours ; latest : derniers résultats ; categories : podiums, dont les places déjà définitives. */
    public function show(string $event, ResultsService $results, DeskService $desk): JsonResponse
    {
        $event = Event::public()->where('type', EventType::Competition)->findOrFail($event);
        $contest = fn (Contest $contest): array => [
            'id' => $contest->id, 'number' => $contest->number, 'category' => $contest->draw->category->only(['id', 'label']), 'label' => $contest->label(), 'tatami' => $contest->tatami,
            'white' => ResultsService::fighter($contest->white), 'blue' => ResultsService::fighter($contest->blue),
        ];

        return response()->json(['data' => [
            'live' => $results->live($event)->map(fn (Contest $row): array => [...$contest($row), 'score' => $desk->watch($row)]),
            'latest' => $results->latest($event)->map(fn (Contest $row): array => [...$contest($row), ...$row->outcome()]),
            'categories' => $results->categories($event)->map(fn (array $row): array => [
                ...$row['draw']->category->only(['id', 'label']), 'draw_id' => $row['draw']->id, 'complete' => $row['complete'], 'contests_done' => $row['done'], 'contests_total' => $row['total'],
                'places' => array_map(ResultsService::row(...), $row['places']),
            ]),
        ]]);
    }
}
