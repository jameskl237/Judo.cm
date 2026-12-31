<?php

namespace App\Models;

use App\Contracts\Payable;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** Commande de la boutique. Aucun champ en affectation de masse : tout passe par OrderService. */
class Order extends Model implements Payable
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'integer', 'status' => OrderStatus::class, 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Null : pour l'acheteur lui-même. @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('id');
    }

    /** @return HasMany<OrderStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(OrderStep::class)->orderBy('id');
    }

    /** Le dernier essai de paiement. @return MorphOne<Payment, $this> */
    public function payment(): MorphOne
    {
        return $this->morphOne(Payment::class, 'payable')->latestOfMany();
    }

    /** @return Attribute<string, never> */
    protected function holderName(): Attribute
    {
        return Attribute::get(fn (): string => $this->number);
    }

    public function awaitsPayment(): bool
    {
        return $this->status === OrderStatus::Unpaid;
    }

    public function paymentAmount(): int
    {
        return $this->amount;
    }

    public function paymentLabel(): string
    {
        return __('Commande :number', ['number' => $this->number]);
    }

    public function payerClubId(): ?string
    {
        return $this->club_id;
    }

    public function paymentUrl(): string
    {
        return route('orders.show', $this);
    }
}
