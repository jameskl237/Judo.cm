<?php

namespace App\Models;

use App\Enums\EntryStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
