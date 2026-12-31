<?php

namespace App\Livewire\Academy;

use App\Models\ExamGrade;
use App\Services\Academy\CandidateService;
use App\Services\Academy\ExamService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Un passage : ses conditions par DAN, réglées par le staff (ACA-04), et les dossiers que ce compte peut voir (ACA-05). */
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

    public function render(ExamService $exams, CandidateService $candidates): View
    {
        $this->authorize('view-exams');
        $event = $exams->exams()->findOrFail($this->eventId);
        $grades = $exams->grades($event);

        return view('academy.exam-show', [
            'event' => $event,
            'grades' => $grades,
            'closed' => $exams->dans()->whereNotIn('id', $grades->pluck('grade_id')),
            'editable' => Auth::user()->can('manage-exams') && ! $event->isOver(),
            'candidates' => $candidates->visibleTo(Auth::user())->whereHas('entry', fn (Builder $query) => $query->where('event_id', $event->id))->get()
                ->sortBy(fn ($candidate): array => [$candidate->examGrade->grade->position, $candidate->entry->athlete->last_name])->values(),
        ])->title($event->title);
    }
}
