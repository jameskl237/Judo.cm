<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventType;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\VideoStream;
use App\Services\Media\VideoStreamService;
use Illuminate\Http\JsonResponse;

/** Directs en cours d'une compétition (VID-03), publics. L'adresse et la clé des caméras ne sortent jamais. */
class VideoStreamController extends Controller
{
    public function index(string $event, VideoStreamService $streams): JsonResponse
    {
        $event = Event::public()->where('type', EventType::Competition)->findOrFail($event);

        return response()->json(['data' => $streams->live($event)->map(fn (VideoStream $stream): array => [
            'tatami' => $stream->tatami, 'live_since' => $stream->live_since->toIso8601String(), 'playback_url' => $stream->address('playback_url'), 'delay_seconds' => $stream->delay_seconds,
        ])->values()]);
    }
}
