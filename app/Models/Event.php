<?php

namespace App\Models;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\ScopeType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

// Le statut et les publications ne passent que par les services Events.
#[Fillable(['type', 'title', 'region_id', 'city', 'venue', 'starts_on', 'ends_on', 'entry_deadline', 'min_grade_id', 'entry_fee', 'description', 'competition_level_id'])]
class Event extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => EventType::class, 'status' => EventStatus::class,
            'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'entry_deadline' => 'immutable_date',
            'category_change_fee' => 'integer', 'entry_fee' => 'integer', 'published_at' => 'datetime', 'entries_published_at' => 'datetime', 'draw_settings' => 'array',
            'contest_settings' => 'array', 'contests_planned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsTo<Grade, $this> */
    public function minGrade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** @return HasMany<EventCategory, $this> */
    public function categories(): HasMany
    {
        return $this->hasMany(EventCategory::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Entry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    /** Sans les engagements retirés. @return HasMany<Entry, $this> */
    public function activeEntries(): HasMany
    {
        return $this->entries()->where('status', '!=', EntryStatus::Withdrawn);
    }

    /** Staff technique et arbitres retenus (EVT-09), experts du jury (ACA-06). @return HasMany<RoleAssignment, $this> */
    public function designations(): HasMany
    {
        return $this->hasMany(RoleAssignment::class, 'scope_id')->where('scope_type', ScopeType::Event)->orderBy('id');
    }

    /** Le jour au Cameroun : une date limite se termine à minuit, heure de Douala. */
    public static function today(): string
    {
        return now('Africa/Douala')->toDateString();
    }

    /** Ses points au classement national ; sans niveau, elle n'en donne aucun. @return BelongsTo<CompetitionLevel, $this> */
    public function competitionLevel(): BelongsTo
    {
        return $this->belongsTo(CompetitionLevel::class);
    }

    public function hasStarted(): bool
    {
        return $this->starts_on->toDateString() <= self::today();
    }

    public function isOver(): bool
    {
        return $this->ends_on->toDateString() < self::today();
    }

    public function acceptsEntries(): bool
    {
        return $this->status === EventStatus::Published && $this->entry_deadline !== null
            && $this->entry_deadline->toDateString() >= self::today();
    }

    /** « 5 000 FCFA par athlète » @return Attribute<string, never> */
    protected function entryFeeLabel(): Attribute
    {
        return Attribute::get(fn (): string => $this->entry_fee === null ? __('Gratuit')
            : __(':amount FCFA par :choice', ['amount' => number_format($this->entry_fee, 0, ',', ' '), 'choice' => $this->type === EventType::Competition ? __('athlète') : __('personne')]));
    }

    /** « Accepté · 10 000 FCFA » @return Attribute<string, never> */
    protected function categoryChange(): Attribute
    {
        return Attribute::get(fn (): string => $this->category_change_fee === null ? __('Non accepté') : __('Accepté · :amount FCFA', ['amount' => number_format($this->category_change_fee, 0, ',', ' ')]));
    }

    /** Un brouillon annulé n'a jamais été public et le reste. @param Builder<Event> $query */
    #[Scope]
    protected function public(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    /** @param Builder<Event> $query */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->where('ends_on', '>=', self::today());
    }

    /** Chaque mot doit se trouver dans le titre ou la ville. @param Builder<Event> $query */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        foreach (array_filter(explode(' ', Str::squish($term)), fn (string $word): bool => $word !== '') as $word) {
            $query->whereAny(['title', 'city'], 'like', '%'.addcslashes($word, '%_\\').'%');
        }
    }

    /** « 14–15 mars 2027 » @return Attribute<string, never> */
    protected function dates(): Attribute
    {
        return Attribute::get(fn (): string => self::period($this->starts_on, $this->ends_on));
    }

    public static function period(CarbonInterface $from, CarbonInterface $to): string
    {
        return match (true) {
            $from->equalTo($to) => $to->isoFormat(__('D MMMM YYYY')),
            $from->isSameMonth($to) => __(':from–:to :month', ['from' => $from->day, 'to' => $to->day, 'month' => $to->isoFormat(__('MMMM YYYY'))]),
            default => $from->isoFormat(__('D MMMM')).' – '.$to->isoFormat(__('D MMMM YYYY')),
        };
    }

    /** @return Attribute<string, never> */
    protected function place(): Attribute
    {
        return Attribute::get(fn (): string => implode(' · ', array_filter([$this->city, $this->venue])));
    }
}
