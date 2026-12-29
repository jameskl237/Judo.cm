<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DrawResource;
use App\Models\Draw;
use App\Models\Event;
use App\Services\Competition\DrawService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DrawController extends Controller
{
    public function __construct(private DrawService $draws) {}

    /** Public : les tirages publiés. */
    public function index(string $event): AnonymousResourceCollection
    {
        return DrawResource::collection($this->draws->public(Event::public()->findOrFail($event))->with(DrawResource::RELATIONS)->orderBy('id')->get());
    }

    /** event_category_id, puis format et seeds facultatifs. */
    public function store(Request $request, Event $event): JsonResponse
    {
        $draw = $this->draws->generate($request->user(), $event, $request->string('event_category_id')->toString(), $request->only(['format', 'seeds']));

        return (new DrawResource($draw->load(DrawResource::RELATIONS)))->response()->setStatusCode(201);
    }

    public function configure(Request $request, Event $event): JsonResponse
    {
        return response()->json(['data' => $this->draws->settings($this->draws->configure($request->user(), $event, $request->all()))]);
    }

    public function publish(Request $request, Draw $draw): DrawResource
    {
        return new DrawResource($this->draws->publish($request->user(), $draw)->load(DrawResource::RELATIONS));
    }

    public function withdraw(Request $request, Draw $draw): Response
    {
        $this->draws->withdraw($request->user(), $draw, $request->string('reason')->toString());

        return response()->noContent();
    }
}
