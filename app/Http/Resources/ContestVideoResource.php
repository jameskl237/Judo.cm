<?php

namespace App\Http\Resources;

use App\Models\ContestVideo;
use App\Services\Competition\ResultsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ContestVideo */
class ContestVideoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $contest = $this->contest;

        return [
            // « ?t=83 » ajouté à page_url fait commencer la vidéo à 1:23 (VID-11).
            'id' => $this->id, 'page_url' => route('videos.show', $this->id), 'playback_url' => url($this->playback_url), 'starts_at' => $this->starts_at->toIso8601String(), 'ends_at' => $this->ends_at?->toIso8601String(),
            'competition' => $contest->draw->event->only(['id', 'title']), 'category' => $contest->draw->category->only(['id', 'label']),
            'contest' => ['id' => $contest->id, 'stage' => $contest->stage(), 'white' => ResultsService::fighter($contest->white), 'blue' => ResultsService::fighter($contest->blue), ...$contest->outcome()],
        ];
    }
}
