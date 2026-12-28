<?php

namespace App\Http\Resources;

use App\Models\Entry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Entry */
class EntryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'function' => $this->function->value,
            'person' => ['athlete_id' => $this->athlete_id, 'user_id' => $this->user_id, 'name' => $this->person_name],
            'club' => $this->club->only(['id', 'name']),
            'category' => $this->category?->only(['id', 'label']),
            'entered_category' => $this->enteredCategory?->only(['id', 'label']),
            'status' => $this->status->value,
            'fee_amount' => $this->fee_amount,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'withdrawal_reason' => $this->withdrawal_reason,
            'created_at' => $this->created_at->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
        ];
    }
}
