<?php

namespace App\Services\Academy;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\ExamOutcome;
use App\Enums\TrialResult;
use App\Models\Candidate;
use App\Models\Event;
use App\Models\ExamGrade;
use App\Models\ExamItem;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Résultats d'un passage de DAN (ACA-07) : une épreuve à la fois, puis la liste des admis, DAN par DAN. */
class ExamResultService
{
    public function __construct(private AccessService $access, private AuditLogger $audit, private NotificationService $notifications, private DiplomaService $diplomas) {}

    /** Chaque DAN avec ses candidats validés. @return Collection<int, ExamGrade> */
    public function sheet(User $actor, Event $event): Collection
    {
        $this->authorize($actor);

        return $this->grades($event)->get()->sortBy('grade.position')->values();
    }

    /** Publiés seulement, et sans les autres candidats : un échec ne se montre pas. @return Collection<int, ExamGrade> */
    public function admitted(Event $event): Collection
    {
        return $this->grades($event)->whereNotNull('published_at')->get()->sortBy('grade.position')->values()
            ->each(fn (ExamGrade $exam) => $exam->setRelation('candidates', $exam->candidates->filter(fn (Candidate $candidate): bool => $candidate->outcome() === ExamOutcome::Admitted)->values()));
    }

    public function mark(User $actor, Candidate $candidate, ExamItem $trial, TrialResult $result): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($actor, $candidate, $trial, $result) {
            $exam = $this->lock($candidate->exam_grade_id);
            $this->assertHidden($exam);
            $candidate = Candidate::with('entry')->lockForUpdate()->findOrFail($candidate->id);
            abort_unless($exam->trials()->contains($trial), 404);

            if ($candidate->entry->status !== EntryStatus::Validated) {
                $this->refuse(__('Le dossier de ce candidat n\'est pas validé.'));
            }

            $line = $candidate->results()->where('exam_item_id', $trial->id)->first() ?? $candidate->results()->make()->forceFill(['exam_item_id' => $trial->id]);

            if ($line->result === $result) {
                return;
            }

            $line->forceFill(['result' => $result, 'recorded_by_id' => $actor->id])->save();
            $this->audit->record('passage.resultat', $actor, $candidate->entry, ['epreuve' => $trial->name, 'resultat' => $result->value]);
        });
    }

    /** Les admis deviennent publics et reçoivent leur diplôme et leur grade ; chaque candidat et son club sont prévenus. */
    public function publish(User $actor, ExamGrade $exam): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($actor, $exam) {
            $exam = $this->lock($exam->id);
            $this->assertHidden($exam);
            $candidates = $this->validated($exam->candidates()->getQuery())->get()->each->setRelation('examGrade', $exam);

            if ($candidates->isEmpty()) {
                $this->refuse(__('Aucun candidat validé pour ce DAN.'));
            }

            if ($waiting = $candidates->filter(fn (Candidate $candidate): bool => $candidate->outcome() === null)->pluck('entry.person_name')->all()) {
                $this->refuse(__('Il manque des résultats pour : :names', ['names' => implode(', ', $waiting)]));
            }

            $exam->forceFill(['published_at' => now()])->save();
            $admitted = $candidates->filter(fn (Candidate $candidate): bool => $candidate->outcome() === ExamOutcome::Admitted);
            $this->audit->record('passage.publication', $actor, $exam->event, ['dan' => $exam->grade->name, 'admis' => $admitted->count(), 'candidats' => $candidates->count()]);
            $this->diplomas->award($actor, $exam, $admitted);

            foreach ($candidates as $candidate) {
                $candidate->entry->athlete->user?->notify($this->alert($candidate->outcome() === ExamOutcome::Admitted
                    ? Phrase::of('Vous êtes admis au :grade', ['grade' => Phrase::of($exam->grade->name)]) : Phrase::of('Résultat de votre passage de DAN'), $exam->event->title, route('dan.candidate', $candidate, absolute: false)));
            }

            foreach ($candidates->groupBy('entry.club_id') as $clubId => $group) {
                $this->notifications->toClub((string) $clubId, $this->alert(Phrase::of('Résultats du :grade publiés', ['grade' => Phrase::of($exam->grade->name)]),
                    Phrase::of(':event · admis : :admitted sur :total', ['event' => $exam->event->title, 'admitted' => $group->intersect($admitted)->count(), 'total' => $group->count()]), route('dan.show', $exam->event_id, absolute: false)));
            }
        });
    }

    /** Pour corriger une erreur : la liste n'est plus publique et les diplômes ne valent plus, jusqu'à la prochaine publication. */
    public function unpublish(User $actor, ExamGrade $exam): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($actor, $exam) {
            $exam = $this->lock($exam->id);

            if ($exam->published_at !== null) {
                $exam->forceFill(['published_at' => null])->save();
                $this->diplomas->revoke($actor, $exam);
                $this->audit->record('passage.correction', $actor, $exam->event, ['dan' => $exam->grade->name]);
            }
        });
    }

    /** @return Builder<ExamGrade> */
    private function grades(Event $event): Builder
    {
        return ExamGrade::with(['grade', 'items', 'candidates' => fn ($query) => $this->validated($query->getQuery())])->where('event_id', $event->id)
            ->afterQuery(fn (Collection $exams) => $exams->each(function (ExamGrade $exam): void {
                $exam->setRelation('candidates', $exam->candidates->sortBy(fn (Candidate $candidate): string => $candidate->entry->athlete->last_name.' '.$candidate->entry->athlete->first_name, SORT_NATURAL | SORT_FLAG_CASE)->values());
                $exam->candidates->each->setRelation('examGrade', $exam);
            }));
    }

    /** @param Builder<Candidate> $query @return Builder<Candidate> */
    private function validated(Builder $query): Builder
    {
        return $query->with(['entry.athlete.user', 'entry.club', 'results', 'diploma'])->whereRelation('entry', 'status', EntryStatus::Validated);
    }

    /** Le passage a commencé ; après sa date, on peut encore saisir et corriger. */
    private function lock(string $examGradeId): ExamGrade
    {
        $exam = ExamGrade::with(['grade', 'items'])->lockForUpdate()->findOrFail($examGradeId);

        if ($exam->event->status !== EventStatus::Published || ! $exam->event->hasStarted()) {
            $this->refuse(__('Les résultats se saisissent à partir du jour du passage.'));
        }

        return $exam;
    }

    private function assertHidden(ExamGrade $exam): void
    {
        if ($exam->published_at !== null) {
            $this->refuse(__('La liste des admis est publiée. Retirez-la pour corriger un résultat.'));
        }
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['results' => $message]);
    }

    private function alert(Phrase $title, string|Phrase $body, string $url): InAppNotification
    {
        return new InAppNotification($title, $body, 'medal', $url);
    }

    private function authorize(User $actor): void
    {
        throw_unless($this->access->canManageExams($actor), AuthorizationException::class, __('Les résultats sont saisis par le staff technique.'));
    }
}
