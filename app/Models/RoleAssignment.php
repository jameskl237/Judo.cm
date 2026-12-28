<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\ScopeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['role', 'scope_type', 'scope_id'])]
class RoleAssignment extends Model
{
    use HasUlids;

    /** Seulement quand le périmètre est un club. @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class, 'scope_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['role' => Role::class, 'scope_type' => ScopeType::class];
    }
}
