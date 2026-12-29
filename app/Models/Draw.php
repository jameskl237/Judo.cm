<?php

namespace App\Models;

use App\Enums\ContestPhase;
use App\Enums\DrawFormat;
use App\Enums\DrawStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Tirage d'une catégorie. Aucun champ en masse : tout passe par DrawService. */
class Draw extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'format' => DrawFormat::class, 'status' => DrawStatus::class, 'settings' => 'array', 'entrants' => 'array', 'warnings' => 'array',
            'published_at' => 'datetime', 'withdrawn_at' => 'datetime',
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

    /** @return HasMany<Contest, $this> */
    public function contests(): HasMany
    {
        return $this->hasMany(Contest::class)->orderBy('round')->orderBy('pool')->orderBy('position');
    }

    /** @return BelongsTo<User, $this> */
    public function drawnBy(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function withdrawnBy(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Le brouillon ou le tirage publié : un seul par catégorie. @param Builder<Draw> $query */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->where('status', '!=', DrawStatus::Withdrawn);
    }

    /** @param Builder<Draw> $query */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', DrawStatus::Published);
    }

    /** Tours du tableau, du premier à la finale. @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, Contest>> */
    public function rounds(): Collection
    {
        return $this->contests->toBase()->where('phase', ContestPhase::Bracket)->groupBy('round')->sortKeysDesc();
    }

    /** @return array<string, int> engagement => tête de série */
    public function seeds(): array
    {
        return array_filter(array_column($this->entrants, 'seed', 'entry_id'));
    }
}
