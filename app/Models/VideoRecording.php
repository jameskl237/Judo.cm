<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Enregistrement d'un direct. Aucun champ en affectation de masse : tout passe par VideoStreamService. */
class VideoRecording extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tatami' => 'integer', 'started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }
}
