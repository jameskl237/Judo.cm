<?php

namespace App\Http\Resources;

use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Draw */
class DrawResource extends JsonResource
{
    public const RELATIONS = ['category', 'contests.white.athlete', 'contests.white.club.region', 'contests.blue.athlete', 'contests.blue.club.region'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $seeds = $this->seeds();
        // « from » dit d'où vient un athlète pas encore connu : « winner:3 », « loser:3 », « pool:A:1 ».
        $side = fn (?Entry $entry, ?string $from): ?array => $entry ? [
            'entry_id' => $entry->id, 'athlete' => ['id' => $entry->athlete_id, 'name' => $entry->person_name],
            'club' => $entry->club->only(['id', 'name']), 'region' => $entry->club->region->code, 'seed' => $seeds[$entry->id] ?? null, 'from' => $from,
        ] : ($from ? ['from' => $from] : null);

        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'category' => $this->category->only(['id', 'label']),
            'format' => $this->format->value,
            'status' => $this->status->value,
            'seed' => $this->seed,
            'fingerprint' => $this->fingerprint,
            'published_at' => $this->published_at?->toIso8601String(),
            'warnings' => $this->warnings,
            'contests' => $this->contests->map(fn (Contest $contest): array => [
                'id' => $contest->id, 'number' => $contest->number, 'phase' => $contest->phase->value, 'pool' => $contest->pool, 'round' => $contest->round,
                'position' => $contest->position, 'label' => $contest->label(), 'state' => $contest->state->value,
                'white' => $side($contest->white, $contest->white_from), 'blue' => $side($contest->blue, $contest->blue_from), 'tatami' => $contest->tatami, ...$contest->outcome(),
            ]),
        ];
    }
}
