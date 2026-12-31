<?php

namespace App\Services\Academy;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Models\Candidate;
use App\Models\Event;
use App\Models\ExamVideo;
use App\Models\User;
use App\Models\VideoUpload;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Media\VideoUploadService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Vidéos d'un passage de DAN, mises en ligne par le staff technique (ACA-08). */
class ExamVideoService
{
    /** Cible d'un envoi qui montre le passage entier. */
    public const WHOLE = 'passage';

    public function __construct(private AccessService $access, private AuditLogger $audit, private CandidateService $candidates) {}

    /**
     * Tout le monde voit le passage entier et les admis. La vidéo d'un autre candidat ne sort pas de son dossier :
     * publique, elle dirait qu'il n'est pas admis.
     *
     * @return Builder<ExamVideo>
     */
    public function visibleTo(?User $user): Builder
    {
        return ExamVideo::with(['event', 'trial', 'candidate.entry.athlete', 'candidate.entry.club', 'candidate.examGrade.grade', 'candidate.diploma'])
            ->whereRelation('event', 'status', EventStatus::Published)
            ->where(fn (Builder $query) => $query->whereNull('candidate_id')->orWhereHas('candidate.diploma')
                ->when($user, fn (Builder $query) => $query->orWhereIn('candidate_id', $this->candidates->visibleTo($user)->select('candidates.id'))))
            ->orderBy('id');
    }

    /** Candidats validés, pour choisir qui est filmé. @return Collection<int, Candidate> */
    public function filmable(User $actor, Event $event): Collection
    {
        $this->authorize($actor);

        return $this->candidates->visibleTo($actor)->whereHas('entry', fn (Builder $query) => $query->where(['event_id' => $event->id, 'status' => EntryStatus::Validated]))->get()
            ->sortBy(fn (Candidate $candidate): string => $candidate->entry->athlete->last_name.' '.$candidate->entry->athlete->first_name, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Commence un envoi, ou reprend celui du même fichier.
     *
     * @param  string  $target  WHOLE, « candidat » ou « candidat-épreuve »
     * @param  array<string, mixed>  $input  name et size, en octets
     */
    public function start(User $actor, Event $event, string $target, array $input): VideoUpload
    {
        $this->authorize($actor);
        $this->assertStarted($event);
        [$candidateId, $trialId] = [...explode('-', $target, 2), null];
        $candidate = $target === self::WHOLE ? null : $this->filmable($actor, $event)->find($candidateId) ?? abort(404);
        abort_if($trialId !== null && ! $candidate?->examGrade->trials()->contains('id', $trialId), 404);

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1', 'max:'.VideoUploadService::MAX_BYTES],
        ], ['size.max' => __('La vidéo dépasse :size Mo. Raccourcissez-la ou baissez sa qualité.', ['size' => intdiv(VideoUploadService::MAX_BYTES, 1024 * 1024)])], ['name' => __('nom du fichier'), 'size' => __('taille du fichier')])->validate();
        $key = ['event_id' => $event->id, 'candidate_id' => $candidate?->id, 'exam_item_id' => $trialId, 'user_id' => $actor->id, 'name' => $data['name'], 'size' => (int) $data['size']];
        $upload = VideoUpload::where($key)->first() ?? (new VideoUpload)->forceFill($key);
        $upload->save();

        return $upload;
    }

    /** @return bool vrai une fois le dernier morceau reçu : la vidéo est en ligne */
    public function append(User $actor, VideoUpload $upload, int $offset, string $bytes): bool
    {
        abort_if($upload->event_id === null, 404);
        $this->authorize($actor);
        throw_unless($upload->user_id === $actor->id, AuthorizationException::class, __('Cet envoi appartient à un autre compte.'));

        if ($upload->isTooLarge($offset, $bytes)) {
            $this->refuse(__('Ce morceau est trop grand.'));
        }

        return DB::transaction(function () use ($actor, $upload, $offset, $bytes): bool {
            $upload = VideoUpload::lockForUpdate()->findOrFail($upload->id);

            if (! $upload->receive($offset, $bytes)) {
                return false;
            }

            $file = new File($upload->path());
            $extension = VideoUploadService::TYPES[$file->getMimeType()] ?? $this->refuse(__('Ce fichier n\'est pas une vidéo MP4, MOV ou WebM.'));
            $video = (new ExamVideo)->forceFill([
                ...$upload->only(['event_id', 'candidate_id', 'exam_item_id']), 'uploaded_by_id' => $actor->id,
                'file' => Storage::disk('local')->putFileAs('exam-videos', $file, Str::ulid().'.'.$extension) ?: throw new RuntimeException('Vidéo non enregistrée.'),
            ]);
            $video->save();
            $this->audit->record('passage.video', $actor, $video->event, $this->details($video));
            $upload->discard();

            return true;
        });
    }

    /** Le staff technique, ou la fédération à la demande d'une personne filmée. Le fichier est effacé. */
    public function delete(User $actor, ExamVideo $video): void
    {
        throw_unless($this->canDelete($actor), AuthorizationException::class, __('Vous ne pouvez pas supprimer cette vidéo.'));

        DB::transaction(function () use ($actor, $video) {
            $this->audit->record('passage.video_supprimee', $actor, $video->event, $this->details($video));
            $video->delete();
            DB::afterCommit(fn () => Storage::disk('local')->delete($video->file));
        });
    }

    public function canDelete(?User $actor): bool
    {
        return $actor !== null && ($this->access->canManageExams($actor) || $this->access->canWithdrawVideos($actor));
    }

    /** @return array<string, ?string> */
    private function details(ExamVideo $video): array
    {
        return ['candidat' => $video->candidate?->entry->person_name, 'epreuve' => $video->trial?->name];
    }

    private function assertStarted(Event $event): void
    {
        if ($event->status !== EventStatus::Published || ! $event->hasStarted()) {
            $this->refuse(__('Les vidéos s\'ajoutent à partir du jour du passage.'));
        }
    }

    private function authorize(User $actor): void
    {
        throw_unless($this->access->canManageExams($actor), AuthorizationException::class, __('Les vidéos d\'un passage sont ajoutées par le staff technique.'));
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
