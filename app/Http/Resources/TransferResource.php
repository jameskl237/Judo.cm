<?php

namespace App\Http\Resources;

use App\Models\Transfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transfer */
class TransferResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'athlete' => ['id' => $this->athlete->id, 'name' => $this->athlete->full_name],
            'from_club' => $this->fromClub->only(['id', 'name', 'city']),
            'to_club' => $this->toClub->only(['id', 'name', 'city']),
            'status' => $this->status->value,
            'requested_by_club' => $this->requested_by_club,
            'club_accepted_at' => $this->club_accepted_at?->toIso8601String(),
            'refused_by_club' => $this->refused_by_club,
            'refusal_reason' => $this->refusal_reason,
            'created_at' => $this->created_at->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
        ];
    }
}
