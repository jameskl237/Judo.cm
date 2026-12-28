<?php

namespace App\Models;

use App\Enums\TransferStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Aucun champ en affectation de masse : tout passe par TransferService.
class Transfer extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TransferStatus::class, 'requested_by_club' => 'boolean', 'club_accepted_at' => 'datetime',
            'refused_by_club' => 'boolean', 'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Athlete, $this> */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    /** @return BelongsTo<Club, $this> */
    public function fromClub(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** @return BelongsTo<Club, $this> */
    public function toClub(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
