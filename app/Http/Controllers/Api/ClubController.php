<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClubResource;
use App\Models\Club;
use App\Models\User;
use App\Services\Federation\ClubService;
use App\Services\Identity\AccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ClubController extends Controller
{
    public function __construct(private ClubService $clubs) {}

    public function index(Request $request, AccessService $access): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:5'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $user = $request->user('sanctum');
        $federal = $user instanceof User && $access->canManageClubs($user);

        return ClubResource::collection(
            Club::with($federal ? ['region', 'manager'] : ['region'])
                ->search($filters['q'] ?? '')
                ->when(! $federal, fn ($query) => $query->where('active', true))
                ->when($filters['region'] ?? null, fn ($query, $code) => $query->whereRelation('region', 'code', $code))
                ->orderBy('name')
                ->paginate($filters['per_page'] ?? 20)
                ->withQueryString()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate($this->managerRules());
        $club = $this->clubs->create($request->user(), $request->all(), $request->input('manager'), $request->file('logo'));

        return (new ClubResource($club))->response()->setStatusCode(201);
    }

    public function update(Request $request, Club $club): ClubResource
    {
        $request->validate(['active' => ['sometimes', 'boolean'], ...$this->managerRules()]);

        return DB::transaction(function () use ($request, $club): ClubResource {
            $club = $this->clubs->update($request->user(), $club, $request->all(), $request->input('manager'), $request->file('logo'));

            if ($request->has('active')) {
                $this->clubs->setActive($request->user(), $club, $request->boolean('active'));
            }

            return new ClubResource($club);
        });
    }

    /** @return array<string, list<string>> */
    private function managerRules(): array
    {
        return ['manager' => ['nullable', 'array'], 'logo' => ['nullable', 'file']];
    }
}
