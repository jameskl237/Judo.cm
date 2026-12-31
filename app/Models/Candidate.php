<?php

namespace App\Models;

use App\Enums\EntryStatus;
use App\Enums\ExamOutcome;
use App\Enums\TrialResult;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Dossier d'un candidat à un DAN. Aucun champ en affectation de masse : tout passe par CandidateService. */
class Candidate extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['graded_on' => 'immutable_date'];
    }

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /** @return BelongsTo<ExamGrade, $this> */
    public function examGrade(): BelongsTo
    {
        return $this->belongsTo(ExamGrade::class);
    }

    /** @return HasMany<CandidateDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(CandidateDocument::class);
    }

    /** @return HasMany<CandidateResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(CandidateResult::class);
    }

    /** Seulement s'il est encore valable. @return HasOne<Diploma, $this> */
    public function diploma(): HasOne
    {
        return $this->hasOne(Diploma::class)->whereNull('revoked_at');
    }

    /** @return HasMany<ExamVideo, $this> */
    public function videos(): HasMany
    {
        return $this->hasMany(ExamVideo::class)->orderBy('id');
    }

    /** Admis avec toutes les épreuves réussies ; null tant qu'il en manque une. */
    public function outcome(): ?ExamOutcome
    {
        $trials = $this->examGrade->trials()->pluck('id');
        $results = $this->results->whereIn('exam_item_id', $trials)->pluck('result');

        return match (true) {
            $trials->isEmpty() || $results->count() < $trials->count() => null,
            $results->every(fn (TrialResult $result): bool => $result === TrialResult::Passed) => ExamOutcome::Admitted,
            $results->every(fn (TrialResult $result): bool => $result === TrialResult::Absent) => ExamOutcome::Absent,
            default => ExamOutcome::Rejected,
        };
    }

    /** Pièces pas encore déposées. @return Collection<int, ExamItem> */
    public function missing(): Collection
    {
        return $this->examGrade->documents()->whereNotIn('id', $this->documents->pluck('exam_item_id'))->values();
    }

    /** Le dossier se complète jusqu'à la date limite, tant que la fédération ne l'a pas validé. */
    public function isOpen(): bool
    {
        return in_array($this->entry->status, [EntryStatus::Unpaid, EntryStatus::Pending], true) && $this->entry->event->acceptsEntries();
    }
}
