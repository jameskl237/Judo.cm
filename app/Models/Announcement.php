<?php

namespace App\Models;

use App\Enums\Audience;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Aucun champ en affectation de masse : tout passe par AnnouncementService.
class Announcement extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'audiences' => AsEnumCollection::of(Audience::class), 'by_email' => 'boolean',
            'recipients_count' => 'integer', 'read_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}
