<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContestVideoResource;
use App\Services\Media\ContestVideoService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VideoController extends Controller
{
    /** GET /videos?athlete=…&competition=…&category=…&q=… (VID-07), public. */
    public function index(Request $request, ContestVideoService $videos): AnonymousResourceCollection
    {
        $filters = $request->validate([
            ...array_fill_keys(['athlete', 'competition', 'category'], ['nullable', 'string', 'max:26']),
            'q' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return ContestVideoResource::collection($videos->published([...$filters, 'event' => $filters['competition'] ?? null])->paginate($filters['per_page'] ?? 20)->withQueryString());
    }

    public function show(string $video, ContestVideoService $videos): ContestVideoResource
    {
        return new ContestVideoResource($videos->published()->findOrFail($video));
    }
}
