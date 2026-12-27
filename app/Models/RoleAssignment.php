<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\ScopeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['role', 'scope_type', 'scope_id'])]
class RoleAssignment extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['role' => Role::class, 'scope_type' => ScopeType::class];
    }
}
