<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EntryResource;
use App\Models\Entry;
use App\Models\Event;
use App\Services\Events\EntryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class EntryController extends Controller
{
    private const RELATIONS = ['athlete', 'user', 'club', 'category'];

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

    public function destroy(Request $request, Entry $entry): Response
    {
        $this->entries->withdraw($request->user(), $entry);

        return response()->noContent();
    }
}
