<?php

namespace App\Services\Media;

use App\Contracts\VideoProvider;
use App\Enums\ContestState;
use App\Models\Contest;
use App\Models\ContestVideo;
use App\Models\Event;
use App\Models\User;
use App\Models\VideoUpload;
use App\Services\Competition\DeskService;
use App\Services\Competition\ScheduleService;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Vidéo d'un combat filmée hors direct (VID-08). Le fichier arrive par petits morceaux : une coupure du réseau
 * ne fait pas tout recommencer, et la taille n'est pas limitée par le réglage du serveur.
 */
class VideoUploadService
{
    /** Quelques minutes filmées au téléphone. */
    public const MAX_BYTES = 500 * 1024 * 1024;

    /** Taille conseillée d'un morceau, et la plus grande acceptée. */
    public const CHUNK_BYTES = 1024 * 1024;

    private const MAX_CHUNK_BYTES = 2 * self::CHUNK_BYTES;

    /** Le contenu du fichier décide, pas son nom. */
    private const TYPES = ['video/mp4' => 'mp4', 'video/x-m4v' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm'];

    public function __construct(private AccessService $access, private AuditLogger $audit, private DeskService $desk, private ScheduleService $schedule) {}

    /** Combats joués qui attendent une vidéo. @return Collection<int, Contest> */
    public function missing(User $actor, Event $event): Collection
    {
        $this->authorize($actor, $event);

        return $this->schedule->contests($event)->with(['white.athlete', 'blue.athlete'])->where('state', ContestState::Finished)->whereNotNull('called_at')
            ->doesntHave('video')->orderBy('finished_at')->get();
    }

    /**
     * Commence un envoi, ou reprend celui du même fichier après une page fermée.
     *
     * @param  array<string, mixed>  $input  name et size, en octets
     */
    public function start(User $actor, Contest $contest, array $input): VideoUpload
    {
        $this->authorize($actor, $contest->draw->event);
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1', 'max:'.self::MAX_BYTES],
        ], ['size.max' => __('La vidéo dépasse :size Mo. Raccourcissez-la ou baissez sa qualité.', ['size' => intdiv(self::MAX_BYTES, 1024 * 1024)])], ['name' => __('nom du fichier'), 'size' => __('taille du fichier')])->validate();
        $this->assertAwaited($contest);
        $key = ['contest_id' => $contest->id, 'user_id' => $actor->id, 'name' => $data['name'], 'size' => (int) $data['size']];

        if ($upload = VideoUpload::where($key)->first()) {
            return $upload;
        }

        $upload = (new VideoUpload)->forceFill($key);
        $upload->save();

        return $upload;
    }

    /**
     * Ajoute un morceau. Reçu à la mauvaise place, il est ignoré : received() dit où reprendre.
     *
     * @return ContestVideo|null la vidéo en ligne, une fois le dernier morceau reçu
     */
    public function append(User $actor, VideoUpload $upload, int $offset, string $bytes): ?ContestVideo
    {
        if ($upload->user_id !== $actor->id) {
            throw new AuthorizationException(__('Cet envoi appartient à un autre compte.'));
        }

        $this->authorize($actor, $upload->contest->draw->event);

        if (strlen($bytes) > self::MAX_CHUNK_BYTES || $offset + strlen($bytes) > $upload->size) {
            $this->refuse(__('Ce morceau est trop grand.'));
        }

        // Une seule requête à la fois : un morceau renvoyé ne s'écrit pas deux fois et la vidéo ne se publie qu'une fois.
        return DB::transaction(function () use ($actor, $upload, $offset, $bytes): ?ContestVideo {
            $upload = VideoUpload::lockForUpdate()->findOrFail($upload->id);

            if ($offset === $upload->received() && $bytes !== '') {
                $this->write($upload, $bytes);
                $upload->touch();
            }

            return $upload->received() === $upload->size ? $this->finish($actor, $upload) : null;
        });
    }

    /** Efface les envois abandonnés depuis un jour. */
    public function purge(): void
    {
        VideoUpload::where('updated_at', '<', now()->subDay())->get()->each($this->discard(...));
    }

    private function write(VideoUpload $upload, string $bytes): void
    {
        Storage::disk('local')->makeDirectory('video-uploads');
        $received = $upload->received();

        if (@file_put_contents($upload->path(), $bytes, FILE_APPEND | LOCK_EX) !== strlen($bytes)) {
            // Disque plein : le morceau incomplet part, l'envoi pourra reprendre.
            if ($file = @fopen($upload->path(), 'r+')) {
                ftruncate($file, $received);
                fclose($file);
            }

            abort(507, __('Le serveur n\'a plus de place pour cette vidéo.'));
        }
    }

    private function finish(User $actor, VideoUpload $upload): ContestVideo
    {
        $contest = Contest::with('draw.event')->lockForUpdate()->findOrFail($upload->contest_id);
        $this->assertAwaited($contest);
        $extension = self::TYPES[(new File($upload->path()))->getMimeType()] ?? null;

        if ($extension === null) {
            $this->refuse(__('Ce fichier n\'est pas une vidéo MP4, MOV ou WebM.'));
        }

        $provider = app(VideoProvider::class);

        try {
            $clip = $provider->store($upload->path(), $extension);
        } catch (Throwable $e) {
            report($e);
            // Le fichier reste : renvoyer un morceau vide suffit pour réessayer.
            abort(503, __('Le service vidéo ne répond pas. Réessayez dans quelques minutes.'));
        }

        $video = (new ContestVideo)->forceFill([
            'contest_id' => $contest->id, 'uploaded_by_id' => $actor->id, 'provider' => $provider->name(), 'provider_reference' => $clip->reference, 'playback_url' => $clip->playbackUrl,
            'starts_at' => $this->desk->played($contest)['from'] ?? $contest->finished_at,
        ]);
        $video->save();
        $this->audit->record('video.ajout', $actor, $contest->draw->event, ContestVideoService::details($video));
        $this->discard($upload);

        return $video;
    }

    /** Un résultat rouvert, une vidéo déjà là ou retirée par la fédération : rien à ajouter. */
    private function assertAwaited(Contest $contest): void
    {
        if ($contest->state !== ContestState::Finished || $contest->called_at === null) {
            $this->refuse(__('La vidéo s\'ajoute après la validation du résultat.'));
        }

        if ($video = $contest->video()->first()) {
            $this->refuse($video->withdrawn_at ? __('La fédération a retiré la vidéo de ce combat.') : __('Ce combat a déjà une vidéo.'));
        }
    }

    private function discard(VideoUpload $upload): void
    {
        $upload->delete();
        // Après la transaction : si elle échoue, le fichier est encore là.
        DB::afterCommit(fn () => Storage::disk('local')->delete("video-uploads/{$upload->id}"));
    }

    private function authorize(User $actor, Event $event): void
    {
        throw_unless($this->access->canBroadcast($actor, $event->id), AuthorizationException::class, __('Vous n\'êtes pas désigné pour gérer les vidéos de cet événement.'));
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
