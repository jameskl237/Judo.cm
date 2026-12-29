<?php

namespace App\Models;

use App\Contracts\Payable;
use App\Enums\EntryStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** Frais de plusieurs engagements d'un club, payés en une fois (EVT-07). Tout passe par EntryFeeService. */
class EntryFee extends Model implements Payable
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsToMany<Entry, $this> */
    public function entries(): BelongsToMany
    {
        return $this->belongsToMany(Entry::class)->orderBy('entries.id');
    }

    /** Le dernier essai de paiement. @return MorphOne<Payment, $this> */
    public function payment(): MorphOne
    {
        return $this->morphOne(Payment::class, 'payable')->latestOfMany();
    }

    /** @return Attribute<string, never> */
    protected function holderName(): Attribute
    {
        return Attribute::get(fn (): string => $this->entries->pluck('person_name')->join(', ', ' et '));
    }

    public function awaitsPayment(): bool
    {
        return $this->paid_at === null && $this->event->acceptsEntries()
            && $this->entries->every(fn (Entry $entry): bool => $entry->status === EntryStatus::Unpaid);
    }

    public function paymentAmount(): int
    {
        return $this->amount;
    }

    public function paymentLabel(): string
    {
        return __('Engagement · :title · :holder_name', ['title' => $this->event->title, 'holder_name' => $this->holder_name]);
    }

    public function payerClubId(): ?string
    {
        return $this->club_id;
    }

    public function paymentUrl(): string
    {
        return route('events.show', $this->event_id);
    }
}
