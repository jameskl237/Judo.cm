<?php

namespace App\Models;

use App\Enums\EntryStatus;
use App\Enums\LicenceFunction;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Engagement d'un athlète, d'un coach ou d'un arbitre. Aucun champ en masse : tout passe par EntryService. */
class Entry extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'function' => LicenceFunction::class, 'status' => EntryStatus::class,
            'video_consented_at' => 'datetime', 'decided_at' => 'datetime',
            'fee_amount' => 'integer', 'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<EventCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(EventCategory::class, 'event_category_id');
    }

    /** Le choix du club : la pesée se compare toujours à cette catégorie. @return BelongsTo<EventCategory, $this> */
    public function enteredCategory(): BelongsTo
    {
        return $this->belongsTo(EventCategory::class);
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

    /** Le dossier d'un candidat à un passage de DAN. @return HasOne<Candidate, $this> */
    public function candidate(): HasOne
    {
        return $this->hasOne(Candidate::class);
    }

    /** De la plus récente à la plus ancienne. @return HasMany<WeighIn, $this> */
    public function weighIns(): HasMany
    {
        return $this->hasMany(WeighIn::class)->orderByDesc('id');
    }

    /** La pesée qui compte. @return HasOne<WeighIn, $this> */
    public function weighIn(): HasOne
    {
        return $this->hasOne(WeighIn::class)->latestOfMany();
    }

    /** @return Attribute<string, never> */
    protected function personName(): Attribute
    {
        return Attribute::get(fn (): string => ($this->athlete ?? $this->user)->full_name);
    }
}
