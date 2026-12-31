<?php

namespace App\Models;

use App\Enums\ExamItemKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un DAN ouvert dans un passage. Aucun champ en affectation de masse : tout passe par ExamService. */
class ExamGrade extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['min_age' => 'integer', 'min_months' => 'integer', 'published_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** @return HasMany<ExamItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ExamItem::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Candidate, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }

    /** @return Collection<int, ExamItem> */
    public function documents(): Collection
    {
        return $this->items->where('kind', ExamItemKind::Document)->values();
    }

    /** @return Collection<int, ExamItem> */
    public function trials(): Collection
    {
        return $this->items->where('kind', ExamItemKind::Trial)->values();
    }

    /** Âge atteint dans l'année du passage, comme pour les catégories. Ce qui bloque, ou null. */
    public function ageProblem(Athlete $athlete): ?string
    {
        return $this->event->starts_on->year - $athlete->birth_date->year < $this->min_age ? __('âge minimum : :age ans dans l\'année du passage', ['age' => $this->min_age]) : null;
    }

    public function seniorityProblem(CarbonImmutable $gradedOn): ?string
    {
        return $gradedOn->addMonthsNoOverflow($this->min_months)->gt($this->event->starts_on)
            ? __('il faut :months mois dans le grade actuel le jour du passage', ['months' => $this->min_months]) : null;
    }
}
