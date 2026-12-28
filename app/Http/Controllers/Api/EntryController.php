<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EntryResource;
use App\Http\Resources\PaymentResource;
use App\Models\Entry;
use App\Models\Event;
use App\Services\Events\CategoryChangeService;
use App\Services\Events\EntryFeeService;
use App\Services\Events\EntryService;
use App\Services\Events\WeighInService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class EntryController extends Controller
{
    private const RELATIONS = ['athlete', 'user', 'club', 'category', 'enteredCategory'];

    public function __construct(private EntryService $entries) {}

    /** Ses propres engagements pour un club, tous pour la fédération. */
    public function index(Request $request, Event $event): AnonymousResourceCollection
    {
        return EntryResource::collection(
            $this->entries->visibleTo($request->user())->where('event_id', $event->id)->with(self::RELATIONS)->oldest()->orderBy('id')->paginate(50)
        );
    }

    public function store(Request $request, Event $event): JsonResponse
    {
        $entries = $this->entries->enter($request->user(), $event, $request->all());

        return EntryResource::collection($entries->load(self::RELATIONS))->response()->setStatusCode(201);
    }

    public function update(Request $request, Entry $entry): EntryResource
    {
        $data = $request->validate(['status' => ['required', Rule::in(['validated', 'refused'])], 'reason' => ['nullable', 'string']]);
        $data['status'] === 'validated'
            ? $this->entries->approve($request->user(), $entry->event, [$entry->id])
            : $this->entries->refuse($request->user(), $entry, $data['reason'] ?? null);

        return new EntryResource($entry->refresh()->load(self::RELATIONS));
    }

    /** entry_id, weight, puis hors catégorie : change ou refuse. */
    public function weigh(Request $request, Event $event, WeighInService $weighIns): JsonResponse
    {
        $entry = $event->entries()->findOrFail($request->validate(['entry_id' => ['required', 'string']])['entry_id']);
        $weighIn = $weighIns->record($request->user(), $entry, $request->all());

        return response()->json(['data' => [
            'id' => $weighIn->id, 'weight_kg' => $weighIn->weight_kg, 'decision' => $weighIn->decision->value,
            'category' => $weighIn->category->only(['id', 'label']), 'fee_amount' => $weighIn->fee_amount,
            'entry' => new EntryResource($entry->refresh()->load(self::RELATIONS)),
        ]], 201);
    }

    /** Paie en une fois tout ce que le club doit pour cet événement (EVT-07). */
    public function payAll(Request $request, Event $event, EntryFeeService $fees): JsonResponse
    {
        $clubId = $request->validate(['club_id' => ['required', 'string']])['club_id'];

        return (new PaymentResource($fees->pay($request->user(), $event, $clubId, $request->all(), $request->header('Idempotency-Key'))))->response()->setStatusCode(202);
    }

    /** Frais de surclassement ou de sous-classement de la dernière pesée. */
    public function pay(Request $request, Entry $entry, CategoryChangeService $changes): JsonResponse
    {
        $payment = $changes->pay($request->user(), $entry->weighIn ?? abort(404), $request->all(), $request->header('Idempotency-Key'));

        return (new PaymentResource($payment))->response()->setStatusCode(202);
    }

    public function destroy(Request $request, Entry $entry): Response
    {
        $this->entries->withdraw($request->user(), $entry);

        return response()->noContent();
    }
}
