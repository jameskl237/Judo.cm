<?php

namespace App\Models;

use App\Enums\ContestActionType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une ligne du journal d'un combat : jamais modifiée, jamais effacée. */
class ContestAction extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    /** Le chronomètre se calcule au millième. */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => ContestActionType::class, 'decision' => ContestActionType::class, 'sequence' => 'integer', 'clock_ms' => 'integer', 'golden' => 'boolean', 'occurred_at' => 'immutable_datetime'];
    }

    /** Ce qui compte au tableau : la décision corrigée, ou l'action elle-même ; rien si la décision est retirée. */
    public function decided(): ?ContestActionType
    {
        return $this->type === ContestActionType::Correction ? $this->decision : $this->type;
    }

    /** @return BelongsTo<User, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
