<?php

namespace App\Models;

use App\Enums\PaymentOperator;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\URL;

// L'état d'un paiement ne passe que par PaymentService.
#[Fillable(['amount', 'operator'])]
class Payment extends Model
{
    use HasUlids;

    /** Au-delà, un paiement resté sans réponse n'empêche plus un nouvel essai. */
    private const PENDING_MINUTES = 15;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer', 'operator' => PaymentOperator::class,
            'status' => PaymentStatus::class, 'confirmed_at' => 'datetime',
        ];
    }

    /** L'opérateur n'a pas encore répondu. */
    public function isWaiting(): bool
    {
        return $this->status === PaymentStatus::Pending && $this->created_at->gt(now()->subMinutes(self::PENDING_MINUTES));
    }

    /** @return MorphTo<Model, $this> */
    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Club, $this> */
    public function payerClub(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** @return Attribute<string, never> */
    protected function payerName(): Attribute
    {
        return Attribute::get(fn (): string => $this->payerClub->name ?? $this->payer->full_name);
    }

    /** Lien signé qui expire ; à ne donner qu'à une personne autorisée. @return Attribute<string|null, never> */
    protected function receiptUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->status === PaymentStatus::Confirmed
            ? URL::temporarySignedRoute('receipts.show', now()->addMinutes(30), ['payment' => $this->id]) : null);
    }
}
