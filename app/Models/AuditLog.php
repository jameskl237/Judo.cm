<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Journal d'audit (ADM-12) : on ajoute, on ne modifie ni ne supprime. */
#[Fillable(['actor_id', 'action', 'subject_type', 'subject_id', 'details', 'ip_address'])]
class AuditLog extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException("Le journal d'audit n'est pas modifiable.");
        static::updating($refuse);
        static::deleting($refuse);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
