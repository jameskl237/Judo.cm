<?php

namespace App\Http\Resources;

use App\Models\Entry;
use App\Models\Event;
use App\Models\EventCategory;
use App\Services\Events\EntryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Event */
class EventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'title' => $this->title,
            'region' => $this->region->only(['code', 'name']),
            'city' => $this->city,
            'venue' => $this->venue,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on->toDateString(),
            'entry_deadline' => $this->entry_deadline?->toDateString(),
            'accepts_entries' => $this->resource->acceptsEntries(),
            'min_grade' => $this->minGrade?->only(['id', 'name']),
            'description' => $this->description,
            // Niveau au classement national ; null : aucun point.
            'competition_level' => $this->competitionLevel?->only(['id', 'name']),
            'status' => $this->status->value,
            'cancellation_reason' => $this->cancellation_reason,
            'categories' => $this->categories->map(fn (EventCategory $category): array => [
                ...$category->only(['id', 'label', 'age_name', 'min_age', 'max_age', 'limit_kg', 'over_kg', 'is_over']), 'sex' => $category->sex->value,
            ]),
            // Frais d'engagement en FCFA ; null : gratuit.
            'entry_fee' => $this->entry_fee,
            // Frais de surclassement et de sous-classement ; null : non accepté.
            'category_change_fee' => $this->category_change_fee,
            'entries_published_at' => $this->entries_published_at?->toIso8601String(),
            // La liste publiée, sur la fiche d'un seul événement.
            'published_entries' => $this->when($request->routeIs('api.events.show'), fn () => app(EntryService::class)->published($this->resource)
                ->map(fn (Entry $entry): array => [
                    'athlete' => ['id' => $entry->athlete_id, 'name' => $entry->person_name],
                    'club' => $entry->club->only(['id', 'name']), 'event_category_id' => $entry->event_category_id,
                ])),
        ];
    }
}
