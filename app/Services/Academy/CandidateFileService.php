<?php

namespace App\Services\Academy;

use App\Models\Candidate;
use App\Models\ExamItem;
use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Pièces d'un dossier de DAN (ACA-05), envoyées par morceaux et gardées hors du dossier public. */
class CandidateFileService
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** Le contenu du fichier décide, pas son nom. */
    private const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    public function __construct(private CandidateService $candidates) {}

    /** Commence un envoi, ou reprend celui du même fichier. @param array<string, mixed> $input name et size, en octets */
    public function start(User $actor, Candidate $candidate, ExamItem $item, array $input): VideoUpload
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1', 'max:'.self::MAX_BYTES],
        ], ['size.max' => __('Le fichier dépasse :size Mo.', ['size' => intdiv(self::MAX_BYTES, 1024 * 1024)])], ['name' => __('nom du fichier'), 'size' => __('taille du fichier')])->validate();

        return DB::transaction(function () use ($actor, $candidate, $item, $data): VideoUpload {
            $this->candidates->assertAwaits($actor, $candidate, $item);
            $key = ['candidate_id' => $candidate->id, 'exam_item_id' => $item->id, 'user_id' => $actor->id, 'name' => $data['name'], 'size' => (int) $data['size']];
            $upload = VideoUpload::where($key)->first() ?? (new VideoUpload)->forceFill($key);
            $upload->save();

            return $upload;
        });
    }

    /** @return bool vrai une fois le dernier morceau reçu : la pièce est au dossier */
    public function append(User $actor, VideoUpload $upload, int $offset, string $bytes): bool
    {
        abort_if($upload->event_id !== null || $upload->candidate === null || $upload->examItem === null, 404);
        throw_unless($upload->user_id === $actor->id && $this->candidates->canEdit($actor, $upload->candidate), AuthorizationException::class, __('Cet envoi appartient à un autre compte.'));

        if ($upload->isTooLarge($offset, $bytes)) {
            $this->refuse(__('Ce morceau est trop grand.'));
        }

        return DB::transaction(function () use ($actor, $upload, $offset, $bytes): bool {
            $upload = VideoUpload::lockForUpdate()->findOrFail($upload->id);

            if (! $upload->receive($offset, $bytes)) {
                return false;
            }

            $file = new File($upload->path());
            $extension = self::TYPES[$file->getMimeType()] ?? $this->refuse(__('Choisissez un PDF, un JPG ou un PNG.'));
            $this->candidates->assertAwaits($actor, $upload->candidate, $upload->examItem);
            $path = Storage::disk('local')->putFileAs('candidates', $file, Str::ulid().'.'.$extension) ?: throw new RuntimeException('Pièce non enregistrée.');
            $this->candidates->deposit($actor, $upload->candidate, $upload->examItem, $path);
            $upload->discard();

            return true;
        });
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
