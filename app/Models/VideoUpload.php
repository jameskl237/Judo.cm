<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Envoi d'une vidéo en cours. Aucun champ en affectation de masse : tout passe par VideoUploadService. */
class VideoUpload extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    /** @return BelongsTo<Contest, $this> */
    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    /** Fichier privé, sans extension : rien ne l'ouvre avant sa vérification. */
    public function path(): string
    {
        return Storage::disk('local')->path("video-uploads/{$this->id}");
    }

    /** Octets déjà reçus. */
    public function received(): int
    {
        clearstatcache(true, $this->path());

        return is_file($this->path()) ? (int) filesize($this->path()) : 0;
    }
}
