<?php

namespace App\Http\Controllers\Api;

use App\Enums\LicenceStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\LicenceResource;
use App\Http\Resources\PaymentResource;
use App\Models\Licence;
use App\Services\Federation\LicenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class LicenceController extends Controller
{
    private const RELATIONS = ['season', 'club', 'athlete', 'user', 'payment'];

    public function __construct(private LicenceService $licences) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(LicenceStatus::class)],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return LicenceResource::collection(
            $this->licences->managedBy($request->user())->with(self::RELATIONS)
                ->search($filters['q'] ?? '')
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->withStatus(LicenceStatus::from($status)))
                ->latest()->latest('id')
                ->paginate($filters['per_page'] ?? 20)
                ->withQueryString()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $licence = $this->licences->request($request->user(), $request->all());

        return (new LicenceResource($licence->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function pay(Request $request, Licence $licence): JsonResponse
    {
        $payment = $this->licences->pay($request->user(), $licence, $request->all(), $request->header('Idempotency-Key'));

        return (new PaymentResource($payment))->response()->setStatusCode(202);
    }

    /** validated ou refused pour la fédération, paid pour représenter une licence refusée. */
    public function update(Request $request, Licence $licence): LicenceResource
    {
        $status = $request->validate(['status' => ['required', Rule::in(['validated', 'refused', 'paid'])], 'reason' => ['nullable', 'string']])['status'];
        $licence = match ($status) {
            'validated' => $this->licences->approve($request->user(), $licence),
            'refused' => $this->licences->refuse($request->user(), $licence, $request->input('reason')),
            'paid' => $this->licences->resubmit($request->user(), $licence),
        };

        return new LicenceResource($licence->load(self::RELATIONS));
    }
}
