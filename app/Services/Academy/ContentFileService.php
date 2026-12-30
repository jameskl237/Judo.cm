<?php

namespace App\Services\Academy;

use App\Enums\ContentType;
use App\Models\LearningContent;
use App\Models\User;
use App\Models\VideoUpload;
use App\Services\Identity\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Fichier d'un contenu technique (ACA-01), envoyé par morceaux et gardé hors du dossier public. */
class ContentFileService
{
    public const MAX_BYTES = 500 * 1024 * 1024;

    /** Le contenu du fichier décide, pas son nom. */
    private const TYPES = [
        'video/mp4' => [ContentType::Video, 'mp4'], 'video/x-m4v' => [ContentType::Video, 'mp4'], 'video/quicktime' => [ContentType::Video, 'mov'], 'video/webm' => [ContentType::Video, 'webm'],
        'application/pdf' => [ContentType::Document, 'pdf'],
    ];

    public function __construct(private ContentService $contents, private AuditLogger $audit) {}

    /** Commence un envoi, ou reprend celui du même fichier. @param array<string, mixed> $input name et size, en octets */
    public function start(User $actor, LearningContent $content, array $input): VideoUpload
    {
        $this->contents->authorizeAuthor($actor, $content);
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1', 'max:'.self::MAX_BYTES],
        ], ['size.max' => __('Le fichier dépasse :size Mo.', ['size' => intdiv(self::MAX_BYTES, 1024 * 1024)])], ['name' => __('nom du fichier'), 'size' => __('taille du fichier')])->validate();
        $key = ['learning_content_id' => $content->id, 'user_id' => $actor->id, 'name' => $data['name'], 'size' => (int) $data['size']];
        $upload = VideoUpload::where($key)->first() ?? (new VideoUpload)->forceFill($key);
        $upload->save();

        return $upload;
    }

    /** @return bool vrai une fois le dernier morceau reçu : le contenu a son fichier */
    public function append(User $actor, VideoUpload $upload, int $offset, string $bytes): bool
    {
        abort_if($upload->content === null, 404);
        throw_unless($upload->user_id === $actor->id, AuthorizationException::class, __('Cet envoi appartient à un autre compte.'));
        $this->contents->authorizeAuthor($actor, $upload->content);

        if ($upload->isTooLarge($offset, $bytes)) {
            $this->refuse(__('Ce morceau est trop grand.'));
        }

        return DB::transaction(function () use ($actor, $upload, $offset, $bytes): bool {
            $upload = VideoUpload::lockForUpdate()->findOrFail($upload->id);

            if (! $upload->receive($offset, $bytes)) {
                return false;
            }

            $this->finish($actor, $upload);

            return true;
        });
    }

    private function finish(User $actor, VideoUpload $upload): void
    {
        $file = new File($upload->path());
        [$type, $extension] = self::TYPES[$file->getMimeType()] ?? $this->refuse(__('Ce fichier n\'est ni une vidéo MP4, MOV ou WebM, ni un PDF.'));
        $content = LearningContent::lockForUpdate()->findOrFail($upload->learning_content_id);
        $old = $content->file;
        $path = Storage::disk('local')->putFileAs('academy', $file, Str::ulid().'.'.$extension) ?: throw new RuntimeException('Fichier non enregistré.');
        $this->contents->backToDraft($content);
        $content->forceFill(['type' => $type, 'file' => $path])->save();
        $this->audit->record('contenu.fichier', $actor, $content);
        $upload->discard();

        if ($old !== null) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($old));
        }
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
