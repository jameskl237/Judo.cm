<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Vidéo d'un passage de DAN. Aucun champ en affectation de masse : tout passe par ExamVideoService. */
class ExamVideo extends Model
{
    use HasUlids;

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** Null : le passage entier. @return BelongsTo<Candidate, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    /** Null : toutes ses épreuves. @return BelongsTo<ExamItem, $this> */
    public function trial(): BelongsTo
    {
        return $this->belongsTo(ExamItem::class, 'exam_item_id');
    }

    public function path(): string
    {
        return Storage::disk('local')->path($this->file);
    }

    /** « Jean Ngo · 1er dan · Kata » @return Attribute<string, never> */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => $this->candidate === null ? __('Vue d\'ensemble du passage')
            : implode(' · ', array_filter([$this->candidate->entry->person_name, __($this->candidate->examGrade->grade->name), $this->trial?->name])));
    }
}
