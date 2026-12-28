<?php

namespace App\Http\Resources;

use App\Models\Licence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Licence */
class LicenceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'function' => $this->function->value,
            'holder' => ['athlete_id' => $this->athlete_id, 'user_id' => $this->user_id, 'name' => $this->holder_name],
            'club' => $this->club->only(['id', 'name']),
            'season' => ['id' => $this->season->id, 'name' => $this->season->name, 'ends_on' => $this->season->ends_on->toDateString()],
            'status' => $this->currentStatus()->value,
            'refusal_reason' => $this->refusal_reason,
            'amount' => $this->amount,
            'payment' => $this->payment ? new PaymentResource($this->payment) : null,
            'created_at' => $this->created_at->toIso8601String(),
            'validated_at' => $this->validated_at?->toIso8601String(),
        ];
    }
}
