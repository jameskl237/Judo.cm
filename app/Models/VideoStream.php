<?php

namespace App\Models;

use App\Contracts\VideoProvider;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Direct d'un tatami. Aucun champ en affectation de masse : tout passe par VideoStreamService. */
#[Hidden(['stream_key', 'srt_url'])]
class VideoStream extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tatami' => 'integer', 'delay_seconds' => 'integer', 'stream_key' => 'encrypted', 'srt_url' => 'encrypted', 'live_since' => 'immutable_datetime'];
    }

    /** Adresse complète, vue de la page ouverte : rtmp_url, srt_url ou playback_url. */
    public function address(string $field): ?string
    {
        return $this->$field === null ? null : app(VideoProvider::class)->address($this->$field);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
