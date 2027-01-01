<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

// Le statut et la sécurité du compte ne passent que par les services Identity.
#[Fillable(['last_name', 'first_name', 'email', 'phone', 'position', 'locale'])]
#[Hidden(['password', 'remember_token', 'invitation_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUlids, Notifiable;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'active', 'locale' => 'fr', 'first_name' => '', 'two_factor_email' => false];

    /** Langue des e-mails envoyés à ce compte. */
    public function preferredLocale(): string
    {
        return $this->locale ?: 'fr';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => AccountStatus::class,
            'two_factor_email' => 'boolean',
            'consented_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'invitation_expires_at' => 'datetime',
        ];
    }

    /** @return HasMany<RoleAssignment, $this> */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /** Judokas favoris (ATH-09). @return BelongsToMany<Athlete, $this> */
    public function followedAthletes(): BelongsToMany
    {
        return $this->belongsToMany(Athlete::class, 'athlete_follows');
    }

    /** @return Attribute<string, never> */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /** @return Attribute<string, never> */
    protected function initials(): Attribute
    {
        return Attribute::get(fn (): string => Str::upper(
            Str::substr($this->first_name, 0, 1).Str::substr($this->last_name, 0, 1)
        ));
    }

    /** La photo est privée : ce lien signé expire. @return Attribute<string|null, never> */
    protected function photoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->photo_path
            ? Storage::disk('local')->temporaryUrl($this->photo_path, now()->addMinutes(30)) : null);
    }

    /** Montrée à celui qui scanne le badge, comme sur le badge lui-même. @return Attribute<string|null, never> */
    protected function publicPhotoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->photo_url);
    }

    /** @return list<Role> */
    public function roles(): array
    {
        return array_values($this->roleAssignments->pluck('role')->unique(strict: true)->all());
    }

    public function hasRole(Role $role): bool
    {
        return in_array($role, $this->roles(), true);
    }

    public function isFederal(): bool
    {
        return $this->roleAssignments->contains(fn (RoleAssignment $a): bool => $a->role->isFederal());
    }

    public function isActive(): bool
    {
        return $this->status === AccountStatus::Active;
    }

    /** Obligatoire pour les comptes fédéraux (NF-08), au choix pour les autres. */
    public function requiresTwoFactor(): bool
    {
        return $this->two_factor_email || $this->isFederal();
    }
}
