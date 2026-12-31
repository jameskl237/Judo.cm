<?php

namespace App\Livewire\Academy;

use App\Enums\Role;
use App\Models\ExamGrade;
use App\Services\Academy\CandidateService;
use App\Services\Academy\ExamService;
use App\Services\Events\DesignationService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Un passage : ses conditions par DAN, réglées par le staff (ACA-04), son jury (ACA-06) et les dossiers que ce compte peut voir (ACA-05). */
class ExamShow extends Component
{
    #[Locked]
    public string $eventId;

    /** Le DAN en cours de réglage. */
    public ?string $editing = null;

    public string $min_age = '';

    public string $min_months = '';

    /** Un nom par ligne. */
    public string $documents = '';

    public string $trials = '';

    /** L'expert à ajouter au jury, et sa fonction. */
    public string $user_id = '';

    public string $position = '';

    public function mount(string $event): void
    {
        $this->eventId = $event;
    }

    public function edit(string $gradeId, ExamService $exams): void
    {
        $this->authorize('manage-exams');
        $this->resetErrorBag();
        $grade = $exams->dans()->findOrFail($gradeId);
        $open = $exams->grades($exams->exams()->findOrFail($this->eventId))->firstWhere('grade_id', $gradeId);
        $values = $open ? ['min_age' => $open->min_age, 'min_months' => $open->min_months, 'documents' => $open->documents()->pluck('name')->all(), 'trials' => $open->trials()->pluck('name')->all()] : $exams->suggestion($grade);
        $this->fill(['editing' => $gradeId, 'min_age' => (string) $values['min_age'], 'min_months' => (string) $values['min_months'], 'documents' => implode("\n", $values['documents']), 'trials' => implode("\n", $values['trials'])]);
    }

    public function save(ExamService $exams): void
    {
        $this->resetErrorBag();
        $grade = $exams->dans()->findOrFail($this->editing);
        $exams->configure(Auth::user(), $exams->exams()->findOrFail($this->eventId), $grade, $this->only(['min_age', 'min_months', 'documents', 'trials']));
        $this->reset('editing');
        session()->flash('status', __('Conditions du :grade enregistrées.', ['grade' => __($grade->name)]));
    }

    public function cancel(): void
    {
        $this->resetErrorBag();
        $this->reset('editing');
    }

    public function close(string $id, ExamService $exams): void
    {
        $this->resetErrorBag();
        $exams->close(Auth::user(), ExamGrade::where('event_id', $this->eventId)->findOrFail($id));
        session()->flash('status', __('DAN retiré du passage.'));
    }

    public function addJuror(ExamService $exams, DesignationService $designations): void
    {
        $this->resetErrorBag();
        $designations->designate(Auth::user(), $exams->exams()->findOrFail($this->eventId), ['role' => Role::Expert->value, ...$this->only(['user_id', 'position'])]);
        $this->reset('user_id', 'position');
        session()->flash('status', __('Expert ajouté au jury. Il reçoit une alerte.'));
    }

    public function removeJuror(string $id, ExamService $exams, DesignationService $designations): void
    {
        $this->resetErrorBag();
        $designations->remove(Auth::user(), $exams->exams()->findOrFail($this->eventId), $id);
        session()->flash('status', __('Expert retiré du jury.'));
    }

    public function render(ExamService $exams, CandidateService $candidates, DesignationService $designations): View
    {
        $this->authorize('view-exams');
        $event = $exams->exams()->findOrFail($this->eventId);
        $grades = $exams->grades($event);
        $editable = Auth::user()->can('manage-exams') && ! $event->isOver();

        return view('academy.exam-show', [
            'event' => $event,
            'grades' => $grades,
            'closed' => $exams->dans()->whereNotIn('id', $grades->pluck('grade_id')),
            'editable' => $editable,
            'jury' => Gate::any(['manage-exams', 'manage-events']) ? $event->designations()->where('role', Role::Expert)->with('user')->get() : null,
            'experts' => $editable ? $designations->candidates(Auth::user(), $event, Role::Expert) : collect(),
            'candidates' => $candidates->visibleTo(Auth::user())->whereHas('entry', fn (Builder $query) => $query->where('event_id', $event->id))->get()
                ->sortBy(fn ($candidate): array => [$candidate->examGrade->grade->position, $candidate->entry->athlete->last_name])->values(),
        ])->title($event->title);
    }
}
