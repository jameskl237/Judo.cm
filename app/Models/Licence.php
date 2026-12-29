<?php

namespace App\Models;

use App\Contracts\Payable;
use App\Enums\LicenceFunction;
use App\Enums\LicenceStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

// Aucun champ en affectation de masse : tout passe par LicenceService.
class Licence extends Model implements Payable
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'function' => LicenceFunction::class, 'status' => LicenceStatus::class,
            'amount' => 'integer', 'validated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** @return BelongsTo<Athlete, $this> */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Le dernier essai de paiement. @return MorphOne<Payment, $this> */
    public function payment(): MorphOne
    {
        return $this->morphOne(Payment::class, 'payable')->latestOfMany();
    }

    /** L'état à afficher : une licence non refusée expire avec sa saison. */
    public function currentStatus(): LicenceStatus
    {
        return $this->status !== LicenceStatus::Refused && $this->season->isOver() ? LicenceStatus::Expired : $this->status;
    }

    /** @param Builder<Licence> $query */
    #[Scope]
    protected function withStatus(Builder $query, LicenceStatus $status): void
    {
        $today = today()->toDateString();

        match ($status) {
            LicenceStatus::Expired => $query->where('status', '!=', LicenceStatus::Refused)->whereRelation('season', 'ends_on', '<', $today),
            LicenceStatus::Refused => $query->where('status', $status),
            default => $query->where('status', $status)->whereRelation('season', 'ends_on', '>=', $today),
        };
    }

    /** Numéro de licence, ou nom du titulaire. @param Builder<Licence> $query */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        foreach (array_filter(explode(' ', Str::squish($term)), fn (string $word): bool => $word !== '') as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $names = fn (Builder $query) => $query->whereAny(['last_name', 'first_name'], 'like', $like);
            $query->where(fn (Builder $query) => $query->where('number', 'like', $like)->orWhereHas('athlete', $names)->orWhereHas('user', $names));
        }
    }

    /** @return Attribute<string, never> */
    protected function holderName(): Attribute
    {
        return Attribute::get(fn (): string => ($this->athlete ?? $this->user)->full_name);
    }

    /** Lien signé qui expire vers la licence numérique ; à ne donner qu'à une personne autorisée. @return Attribute<string|null, never> */
    protected function cardUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->number
            ? URL::temporarySignedRoute('licences.card', now()->addMinutes(30), ['licence' => $this->id]) : null);
    }

    public function awaitsPayment(): bool
    {
        return $this->currentStatus() === LicenceStatus::Requested;
    }

    public function paymentAmount(): int
    {
        return $this->amount;
    }

    public function paymentLabel(): string
    {
        return __('Licence :season · :holder_name (:function)', ['season' => $this->season->name, 'holder_name' => $this->holder_name, 'function' => $this->function->label()]);
    }

    public function payerClubId(): ?string
    {
        return $this->club_id;
    }

    public function paymentUrl(): string
    {
        return route('licences', ['licence' => $this->id]);
    }
}
