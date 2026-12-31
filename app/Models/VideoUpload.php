<?php

namespace App\Models;

use App\Services\Media\VideoUploadService;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Fichier envoyé par petits morceaux : la vidéo d'un combat (VideoUploadService), un contenu technique (ContentFileService),
 * une pièce d'un dossier de DAN (CandidateFileService),
 * la vidéo d'un passage (ExamVideoService) ou d'un produit (ProductVideoService).
 * Aucun champ en affectation de masse.
 */
class VideoUpload extends Model
{
    use HasUlids;

    /** Taille conseillée d'un morceau, et la plus grande acceptée. */
    public const CHUNK_BYTES = 1024 * 1024;

    private const MAX_CHUNK_BYTES = 2 * self::CHUNK_BYTES;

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

    /** @return BelongsTo<LearningContent, $this> */
    public function content(): BelongsTo
    {
        return $this->belongsTo(LearningContent::class, 'learning_content_id');
    }

    /** @return BelongsTo<Candidate, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    /** @return BelongsTo<ExamItem, $this> */
    public function examItem(): BelongsTo
    {
        return $this->belongsTo(ExamItem::class);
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

    /** Ajoute un morceau, ligne verrouillée. Reçu à la mauvaise place, il est ignoré : received() dit où reprendre. @return bool vrai si le fichier est complet */
    public function receive(int $offset, string $bytes): bool
    {
        if ($offset === $this->received() && $bytes !== '') {
            $this->write($bytes);
            $this->touch();
        }

        return $this->received() === $this->size;
    }

    public function isTooLarge(int $offset, string $bytes): bool
    {
        return strlen($bytes) > self::MAX_CHUNK_BYTES || $offset + strlen($bytes) > $this->size;
    }

    /** Copie le fichier complet dans un dossier privé, si son contenu est bien une vidéo. @return string son chemin */
    public function storeVideo(string $folder): string
    {
        $file = new File($this->path());
        $extension = VideoUploadService::TYPES[$file->getMimeType()] ?? throw ValidationException::withMessages(['file' => __('Ce fichier n\'est pas une vidéo MP4, MOV ou WebM.')]);

        return Storage::disk('local')->putFileAs($folder, $file, Str::ulid().'.'.$extension) ?: throw new RuntimeException('Vidéo non enregistrée.');
    }

    public function discard(): void
    {
        $this->delete();
        // Après la transaction : si elle échoue, le fichier est encore là.
        DB::afterCommit(fn () => Storage::disk('local')->delete("video-uploads/{$this->id}"));
    }

    private function write(string $bytes): void
    {
        Storage::disk('local')->makeDirectory('video-uploads');
        $received = $this->received();

        if (@file_put_contents($this->path(), $bytes, FILE_APPEND | LOCK_EX) !== strlen($bytes)) {
            // Disque plein : le morceau incomplet part, l'envoi pourra reprendre.
            if ($file = @fopen($this->path(), 'r+')) {
                ftruncate($file, $received);
                fclose($file);
            }

            abort(507, __('Le serveur n\'a plus de place pour cette vidéo.'));
        }
    }
}
