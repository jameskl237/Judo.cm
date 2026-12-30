<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Vidéo d'un combat. Aucun champ en affectation de masse : tout passe par ContestVideoService. */
class ContestVideo extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'withdrawn_at' => 'immutable_datetime', 'clip_removed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Contest, $this> */
    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    /** @return BelongsTo<VideoRecording, $this> */
    public function recording(): BelongsTo
    {
        return $this->belongsTo(VideoRecording::class, 'video_recording_id');
    }

    /** @return BelongsTo<User, $this> */
    public function withdrawnBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'withdrawn_by_id');
    }

    /** Ajoutée à la main puis effacée : aucun enregistrement ne permet de la refaire. */
    public function isLost(): bool
    {
        return $this->clip_removed_at !== null && $this->video_recording_id === null;
    }

    /** « 4:32 », inconnue pour une vidéo ajoutée à la main. @return Attribute<?string, never> */
    protected function duration(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->ends_at === null) {
                return null;
            }

            $seconds = (int) $this->starts_at->diffInSeconds($this->ends_at);

            return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
        });
    }
}
