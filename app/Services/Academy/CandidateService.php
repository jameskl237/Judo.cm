<?php

namespace App\Services\Academy;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\Candidate;
use App\Models\Entry;
use App\Models\Event;
use App\Models\ExamGrade;
use App\Models\ExamItem;
use App\Models\Grade;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Events\EntryService;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Candidatures à un passage de DAN (ACA-05) : le club ou l'athlète inscrit et dépose le dossier. */
class CandidateService
{
    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private NotificationService $notifications,
        private ExamService $exams,
        private EntryService $entries,
    ) {}

    /** Tous pour le staff et la fédération ; ceux du club, ou le sien, pour les autres. @return Builder<Candidate> */
    public function visibleTo(User $actor): Builder
    {
        $clubIds = $this->access->canManageExams($actor) ? null : $this->access->eventClubIds($actor);

        return Candidate::with(['entry.athlete.grade', 'entry.club', 'entry.event', 'examGrade.grade', 'examGrade.items', 'documents', 'results', 'diploma', 'videos.trial'])
            ->when($clubIds !== null, fn (Builder $query) => $query->whereHas('entry', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereIn('club_id', $clubIds)->orWhereHas('athlete', fn (Builder $query) => $query->where('user_id', $actor->id)))));
    }

    /**
     * Athlètes que ce compte peut inscrire, avec le DAN visé ou ce qui bloque.
     *
     * @return Collection<int, array{athlete: Athlete, exam: ?ExamGrade, problem: ?string, candidate: ?Candidate}>
     */
    public function choices(User $actor, Event $event, ?string $clubId = null): Collection
    {
        $grades = $this->exams->grades($event);
        $next = $this->nextGrades();
        $candidates = $this->visibleTo($actor)->whereHas('entry', fn (Builder $query) => $query->where('event_id', $event->id))->get()->keyBy('entry.athlete_id');
        $clubIds = $this->access->eventClubIds($actor);

        return Athlete::with(['grade', 'club'])
            ->where(fn (Builder $query) => $query->where('user_id', $actor->id)->orWhere(fn (Builder $query) => $query
                ->when($clubIds !== null, fn (Builder $query) => $query->whereIn('club_id', $clubIds))->where('club_id', $clubId)))
            ->orderBy('last_name')->orderBy('first_name')->get()->toBase()
            ->map(function (Athlete $athlete) use ($event, $grades, $next, $candidates): array {
                $exam = $grades->firstWhere('grade_id', $next($athlete->grade)?->id);

                return [
                    'athlete' => $athlete, 'exam' => $exam, 'candidate' => $candidates->get($athlete->id),
                    'problem' => $exam === null ? $this->closed($next($athlete->grade)) : ($this->juryProblem($event, $athlete) ?? $exam->ageProblem($athlete) ?? $this->entries->candidateProblem($event, $athlete)),
                ];
            });
    }

    /** @param array<string, mixed> $input athlete_id, graded_on (date du grade actuel) et video_consent */
    public function apply(User $actor, Event $event, array $input): Candidate
    {
        $data = Validator::make($input, [
            'athlete_id' => ['required', 'string'], 'graded_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'video_consent' => ['required', 'accepted'],
        ], ['athlete_id.required' => __('Choisissez un athlète.'), 'video_consent.*' => __('La clause de captation vidéo doit être acceptée.')], ['graded_on' => __('date du grade actuel')])->validate();
        $athlete = Athlete::with('grade')->find($data['athlete_id']);
        throw_unless($athlete !== null && $this->access->canApplyToExam($actor, $athlete->club_id, $athlete->user_id), AuthorizationException::class, __('Vous ne pouvez pas inscrire cet athlète.'));
        $gradedOn = CarbonImmutable::parse($data['graded_on']);

        return DB::transaction(function () use ($actor, $event, $athlete, $gradedOn): Candidate {
            $event = Event::lockForUpdate()->findOrFail($event->id);
            $next = $this->nextGrades()($athlete->grade);
            $exam = $this->exams->grades($event)->firstWhere('grade_id', $next?->id);

            if ($problem = $exam === null ? $this->closed($next) : ($this->juryProblem($event, $athlete) ?? $exam->ageProblem($athlete))) {
                throw ValidationException::withMessages(['athlete_id' => "{$athlete->full_name} : $problem"]);
            }

            if ($problem = $gradedOn->lte($athlete->birth_date) ? __('cette date est avant sa naissance') : $exam->seniorityProblem($gradedOn)) {
                throw ValidationException::withMessages(['graded_on' => "{$athlete->full_name} : $problem"]);
            }

            $entry = $this->entries->enterCandidate($actor, $event, $athlete);
            // Réinscrit après un retrait : son dossier et ses pièces sont repris.
            $candidate = Candidate::where('entry_id', $entry->id)->first() ?? (new Candidate)->forceFill(['entry_id' => $entry->id]);

            if ($candidate->exists && $candidate->exam_grade_id !== $exam->id) {
                $this->discardDocuments($candidate);
            }

            $candidate->forceFill(['exam_grade_id' => $exam->id, 'graded_on' => $gradedOn])->save();
            $this->audit->record('passage.candidature', $actor, $entry, ['dan' => $exam->grade->name]);

            if (! $this->access->canManageEntries($actor, $athlete->club_id)) {
                $this->notifications->toClub($athlete->club_id, new InAppNotification(
                    Phrase::of('Candidature à un passage de DAN'), "{$athlete->full_name} · {$event->title}", 'medal', route('dan.candidate', $candidate, absolute: false),
                ));
            }

            return $candidate;
        });
    }

    /** Le candidat et sa pièce peuvent recevoir un fichier maintenant. */
    public function assertAwaits(User $actor, Candidate $candidate, ExamItem $item): Candidate
    {
        $this->authorizeCandidate($actor, $candidate);
        $entry = Entry::with(['event', 'athlete'])->lockForUpdate()->findOrFail($candidate->entry_id);
        $candidate = Candidate::with('examGrade.items')->findOrFail($candidate->id)->setRelation('entry', $entry);
        abort_unless($candidate->examGrade->documents()->contains($item), 404);

        if (! $candidate->isOpen()) {
            throw ValidationException::withMessages(['file' => __('Ce dossier est fermé : il est validé, retiré, ou la date limite est passée.')]);
        }

        return $candidate;
    }

    /** Remplace la pièce déjà déposée. Dans la transaction de CandidateFileService. */
    public function deposit(User $actor, Candidate $candidate, ExamItem $item, string $path): void
    {
        $candidate = $this->assertAwaits($actor, $candidate, $item);
        $document = $candidate->documents()->where('exam_item_id', $item->id)->first() ?? $candidate->documents()->make()->forceFill(['exam_item_id' => $item->id]);
        $old = $document->file;
        $document->forceFill(['file' => $path, 'uploaded_by_id' => $actor->id])->save();
        $this->audit->record('passage.piece', $actor, $candidate->entry, ['piece' => $item->name]);

        if ($old !== null) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($old));
        }
    }

    /** Jusqu'à la date limite ; les pièces restent pour une nouvelle inscription. */
    public function withdraw(User $actor, Candidate $candidate): void
    {
        $this->authorizeCandidate($actor, $candidate);
        $this->entries->withdrawCandidate($actor, $candidate->entry);
    }

    public function canEdit(User $actor, Candidate $candidate): bool
    {
        return $this->access->canApplyToExam($actor, $candidate->entry->club_id, $candidate->entry->athlete->user_id);
    }

    private function discardDocuments(Candidate $candidate): void
    {
        $files = $candidate->documents()->pluck('file')->all();
        $candidate->documents()->delete();
        DB::afterCommit(fn () => Storage::disk('local')->delete($files));
    }

    /** Le grade juste au-dessus : on ne saute pas un DAN. @return callable(Grade): ?Grade */
    private function nextGrades(): callable
    {
        $grades = Grade::where('active', true)->orderBy('position')->get();

        return fn (Grade $grade): ?Grade => $grades->first(fn (Grade $other): bool => $other->position > $grade->position);
    }

    /** On ne se juge pas soi-même (ACA-06). */
    private function juryProblem(Event $event, Athlete $athlete): ?string
    {
        return $athlete->user_id !== null && $event->designations()->where(['role' => Role::Expert, 'user_id' => $athlete->user_id])->exists()
            ? __('membre du jury de ce passage') : null;
    }

    private function closed(?Grade $next): string
    {
        return $next === null ? __('aucun grade au-dessus du sien') : __('son prochain grade, :grade, n\'est pas ouvert dans ce passage', ['grade' => __($next->name)]);
    }

    private function authorizeCandidate(User $actor, Candidate $candidate): void
    {
        throw_unless($this->canEdit($actor, $candidate), AuthorizationException::class, __('Ce dossier appartient à un autre club.'));
    }
}
