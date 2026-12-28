<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'operator' => $this->operator->value,
            'amount' => $this->amount,
            'receipt_number' => $this->receipt_number,
            'receipt_url' => $this->receipt_url,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
        ];
    }
}
