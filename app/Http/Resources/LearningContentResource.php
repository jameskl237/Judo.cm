<?php

namespace App\Http\Resources;

use App\Models\LearningContent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LearningContent */
class LearningContentResource extends JsonResource
{
    /** @return array<string, mixed> grade : null pour tous les grades */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'description' => $this->description, 'theme' => $this->theme, 'type' => $this->type,
            'grade' => $this->grade?->only(['id', 'name', 'belt']), 'author' => $this->author->full_name, 'published_at' => $this->published_at->toIso8601String(),
            'file_url' => $this->file_url, 'page_url' => route('academy.show', $this->id),
        ];
    }
}
