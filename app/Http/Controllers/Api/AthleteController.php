<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AthleteResource;
use App\Models\Athlete;
use App\Models\Club;
use App\Services\Athletes\AthleteService;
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
