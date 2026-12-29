<?php

namespace App\Models;

use App\Contracts\Payable;
use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\WeighInDecision;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** Pesée officielle (EVT-10). Aucun champ en masse : tout passe par WeighInService. */
class WeighIn extends Model implements Payable
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['weight_kg' => 'float', 'decision' => WeighInDecision::class, 'fee_amount' => 'integer', 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /** La catégorie qui correspond au poids, ou celle de l'engagement après un refus. @return BelongsTo<EventCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(EventCategory::class, 'event_category_id');
    }

    /** @return BelongsTo<User, $this> */
    public function weighedBy(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Le dernier essai de paiement. @return MorphOne<Payment, $this> */
    public function payment(): MorphOne
    {
        return $this->morphOne(Payment::class, 'payable')->latestOfMany();
    }

    /** @return Attribute<string, never> */
    protected function holderName(): Attribute
    {
        return Attribute::get(fn (): string => $this->entry->person_name);
    }

    /** Seule la dernière pesée de l'athlète se paie, tant que le tirage de la nouvelle catégorie n'est pas publié. */
    public function awaitsPayment(): bool
    {
        return $this->fee_amount !== null && $this->paid_at === null && $this->entry->status === EntryStatus::AwaitingPayment
            && $this->entry->weighIn->is($this) && $this->entry->event->status === EventStatus::Published && ! $this->entry->event->isOver()
            && ! Draw::published()->where('event_category_id', $this->event_category_id)->exists();
    }

    public function paymentAmount(): int
    {
        return $this->fee_amount;
    }

    public function paymentLabel(): string
    {
        return "{$this->decision->label()} {$this->category?->label} · {$this->holder_name} · {$this->entry->event->title}";
    }

    public function payerClubId(): ?string
    {
        return $this->entry->club_id;
    }

    public function paymentUrl(): string
    {
        return route('events.show', $this->entry->event_id);
    }
}
