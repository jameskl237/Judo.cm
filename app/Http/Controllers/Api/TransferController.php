<?php

namespace App\Http\Controllers\Api;

use App\Enums\TransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\TransferResource;
use App\Models\Athlete;
use App\Models\Transfer;
use App\Services\Athletes\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class TransferController extends Controller
{
    private const RELATIONS = ['athlete', 'fromClub', 'toClub'];

    public function __construct(private TransferService $transfers) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(TransferStatus::class)],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return TransferResource::collection(
            $this->transfers->visibleTo($request->user())->with(self::RELATIONS)
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->latest()->latest('id')->paginate($filters['per_page'] ?? 20)->withQueryString()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'athlete_id' => ['required', 'string', 'exists:athletes,id'],
            'to_club_id' => ['required', 'string'],
        ]);
        $transfer = $this->transfers->request($request->user(), Athlete::findOrFail($data['athlete_id']), $data['to_club_id']);

        return (new TransferResource($transfer->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function update(Request $request, Transfer $transfer): TransferResource
    {
        $data = $request->validate(['status' => ['required', Rule::in(['accepted', 'approved', 'refused'])], 'reason' => ['nullable', 'string']]);
        $transfer = match ($data['status']) {
            'accepted' => $this->transfers->accept($request->user(), $transfer),
            'approved' => $this->transfers->approve($request->user(), $transfer),
            'refused' => $this->transfers->refuse($request->user(), $transfer, $data['reason'] ?? null),
        };

        return new TransferResource($transfer->load(self::RELATIONS));
    }
}
