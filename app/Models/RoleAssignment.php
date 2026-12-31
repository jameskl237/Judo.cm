<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\ScopeType;
use App\Notifications\Phrase;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['role', 'scope_type', 'scope_id', 'position'])]
class RoleAssignment extends Model
{
    use HasUlids;

    /** Seulement quand le périmètre est un club. @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class, 'scope_id');
    }

    /** Seulement pour une désignation (EVT-09). @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'scope_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Un expert désigné siège au jury du passage (ACA-06). */
    public function duty(): Phrase
    {
        return $this->role === Role::Expert && $this->scope_type === ScopeType::Event ? Phrase::of('Membre du jury') : Phrase::label($this->role);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['role' => Role::class, 'scope_type' => ScopeType::class];
    }
}
