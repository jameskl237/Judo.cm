<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AthleteResource;
use App\Models\Athlete;
use App\Models\Club;
use App\Services\Athletes\AthleteService;
use App\Services\Competition\AthleteHistoryService;
use App\Services\Competition\ResultsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AthleteController extends Controller
{
    private const RELATIONS = ['club.region', 'grade', 'weightCategory'];

    public function __construct(private AthleteService $athletes) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:5'],
            'club' => ['nullable', 'string', 'max:26'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return AthleteResource::collection(
            Athlete::with(self::RELATIONS)
                ->search($filters['q'] ?? '')
                ->when($filters['region'] ?? null, fn ($query, $code) => $query->whereRelation('club.region', 'code', $code))
                ->when($filters['club'] ?? null, fn ($query, $id) => $query->where('club_id', $id))
                ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
                ->paginate($filters['per_page'] ?? 20)
                ->withQueryString()
        );
    }

    public function show(Athlete $athlete): AthleteResource
    {
        return new AthleteResource($athlete->load(self::RELATIONS));
    }

    /** Palmarès, statistiques et derniers combats (ATH-04, ATH-08). */
    public function results(Athlete $athlete, AthleteHistoryService $history): JsonResponse
    {
        $competitions = $history->competitions($athlete);
        [1 => $gold, 2 => $silver, 3 => $bronze] = AthleteHistoryService::medals($competitions);

        return response()->json(['data' => [
            'medals' => ['gold' => $gold, 'silver' => $silver, 'bronze' => $bronze],
            'statistics' => $history->statistics($athlete),
            'competitions' => $competitions->map(fn (array $line): array => [
                'event' => ['id' => $line['event']->id, 'title' => $line['event']->title, 'starts_on' => $line['event']->starts_on->toDateString(), 'ends_on' => $line['event']->ends_on->toDateString()],
                'category' => ['id' => $line['draw']->event_category_id, 'label' => $line['draw']->category->label], 'club' => $line['entry']->club->only(['id', 'name']),
                'place' => $line['place'], 'complete' => $line['complete'],
            ])->all(),
            'contests' => $history->contests($athlete)->map(fn (array $fight): array => [
                'id' => $fight['contest']->id, 'event_id' => $fight['contest']->draw->event_id, 'stage' => $fight['contest']->stage(), 'opponent' => ResultsService::fighter($fight['opponent']),
                'won' => $fight['won'], 'win_reason' => $fight['contest']->win_reason?->value, 'finished_at' => $fight['contest']->finished_at->toIso8601String(), 'video_id' => $fight['contest']->publicVideo?->id,
            ])->all(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['club_id' => ['required', 'string', 'exists:clubs,id'], 'photo' => ['nullable', 'file']]);
        $athlete = $this->athletes->create(
            $request->user(), Club::findOrFail($request->input('club_id')), $request->all(), $request->file('photo'),
        );

        return (new AthleteResource($athlete->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    /** Seule modification ouverte à l'athlète lui-même. */
    public function photo(Request $request, Athlete $athlete): AthleteResource
    {
        $athlete = $this->athletes->updatePhoto($request->user(), $athlete, $request->file('photo'));

        return new AthleteResource($athlete->load(self::RELATIONS));
    }

    public function update(Request $request, Athlete $athlete): AthleteResource
    {
        $request->validate(['club_id' => ['prohibited'], 'photo' => ['nullable', 'file']], [
            'club_id.prohibited' => __('Un changement de club passe par un transfert.'),
        ]);
        $athlete = $this->athletes->update($request->user(), $athlete, $request->all(), $request->file('photo'));

        return new AthleteResource($athlete->load(self::RELATIONS));
    }
}
