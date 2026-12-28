<?php

namespace App\Models;

use App\Enums\LicenceStatus;
use App\Enums\Role;
use Database\Factories\ClubFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Le logo et l'état du club ne passent que par ClubService.
#[Fillable(['region_id', 'name', 'acronym', 'city', 'address', 'founded_on', 'dojo', 'tatami_count'])]
class Club extends Model
{
    /** @use HasFactory<ClubFactory> */
    use HasFactory, HasUlids;

    /** @var array<string, mixed> */
    protected $attributes = ['active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['founded_on' => 'immutable_date', 'tatami_count' => 'integer', 'active' => 'boolean'];
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return HasOneThrough<User, RoleAssignment, $this> */
    public function manager(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, RoleAssignment::class, 'scope_id', 'id', 'id', 'user_id')
            ->where('role_assignments.role', Role::ClubManager);
    }

    /** @return HasMany<Athlete, $this> */
    public function athletes(): HasMany
    {
        return $this->hasMany(Athlete::class);
    }

    /** Licences validées de la saison en cours. @return HasMany<Licence, $this> */
    public function currentLicences(): HasMany
    {
        return $this->hasMany(Licence::class)->where('status', LicenceStatus::Validated)->whereHas('season', fn ($query) => $query
            ->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today()));
    }

    /** @param Builder<Club> $query */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        if (trim($term) !== '') {
            $query->whereAny(['name', 'acronym', 'city'], 'like', '%'.addcslashes(trim($term), '%_\\').'%');
        }
    }

    /** @return Attribute<string|null, never> */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null);
    }

    /** @return Attribute<string, never> */
    protected function initials(): Attribute
    {
        return Attribute::get(fn (): string => Str::upper(Str::substr(
            $this->acronym ?: (str_contains($this->name, ' ') ? Str::initials($this->name) : $this->name), 0, 2
        )));
    }
}
