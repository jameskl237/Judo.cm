<?php

namespace App\Models;

use App\Enums\Sex;
use App\Enums\TransferStatus;
use Carbon\CarbonInterface;
use Database\Factories\AthleteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Le club, le compte, la photo et les consentements ne passent que par AthleteService.
#[Fillable(['last_name', 'first_name', 'birth_date', 'sex', 'grade_id', 'weight_category_id'])]
class Athlete extends Model
{
    /** @use HasFactory<AthleteFactory> */
    use HasFactory, HasUlids;

    public const ADULT_AGE = 18;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'birth_date' => 'immutable_date', 'sex' => Sex::class,
            'consented_at' => 'datetime', 'guardian_consented_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** Le compte de l'athlète lui-même, s'il en a un. @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** @return BelongsTo<WeightCategory, $this> */
    public function weightCategory(): BelongsTo
    {
        return $this->belongsTo(WeightCategory::class);
    }

    /** @return HasMany<Licence, $this> */
    public function licences(): HasMany
    {
        return $this->hasMany(Licence::class);
    }

    /** Licence ou demande de la saison en cours. @return HasOne<Licence, $this> */
    public function currentLicence(): HasOne
    {
        return $this->hasOne(Licence::class)->whereHas('season', fn ($query) => $query
            ->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today()));
    }

    /** Transfert qui attend le club d'arrivée ou la fédération. @return HasOne<Transfer, $this> */
    public function pendingTransfer(): HasOne
    {
        return $this->hasOne(Transfer::class)->whereIn('status', TransferStatus::OPEN);
    }

    /** Âge atteint dans l'année civile : il fixe la catégorie et le tarif. */
    public static function sportingAge(CarbonInterface $birthDate): int
    {
        return today()->year - $birthDate->year;
    }

    public function isMinor(): bool
    {
        return $this->birth_date->gt(today()->subYears(self::ADULT_AGE));
    }

    /** Chaque mot doit se trouver dans le nom ou le prénom. @param Builder<Athlete> $query */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        foreach (array_filter(explode(' ', Str::squish($term)), fn (string $word): bool => $word !== '') as $word) {
            $query->whereAny(['last_name', 'first_name'], 'like', '%'.addcslashes($word, '%_\\').'%');
        }
    }

    /** @return Attribute<string, never> */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => $this->first_name.' '.$this->last_name);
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

    /** Photo de la fiche publique, jamais celle d'un mineur. @return Attribute<string|null, never> */
    protected function publicPhotoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->isMinor() ? null : $this->photo_url);
    }
}
