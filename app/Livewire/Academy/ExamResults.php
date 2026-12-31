<?php

namespace App\Livewire\Academy;

use App\Enums\TrialResult;
use App\Models\Candidate;
use App\Models\ExamGrade;
use App\Models\ExamItem;
use App\Services\Academy\ExamResultService;
use App\Services\Academy\ExamService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Saisie du staff, le jour du passage : chaque résultat est enregistré au premier appui (ACA-07). */
class ExamResults extends Component
{
    #[Locked]
    public string $eventId;

    public function mount(string $event): void
    {
        $this->eventId = $event;
    }

    public function mark(string $candidateId, string $trialId, string $result, ExamResultService $results): void
    {
        $this->resetErrorBag();
        $candidate = Candidate::whereHas('examGrade', fn (Builder $query) => $query->where('event_id', $this->eventId))->findOrFail($candidateId);
        $results->mark(Auth::user(), $candidate, ExamItem::findOrFail($trialId), TrialResult::tryFrom($result) ?? abort(404));
    }

    public function publish(string $id, ExamResultService $results): void
    {
        $this->resetErrorBag();
        $results->publish(Auth::user(), ExamGrade::where('event_id', $this->eventId)->findOrFail($id));
        session()->flash('status', __('Liste des admis publiée, diplômes créés. Les candidats et leurs clubs sont prévenus.'));
    }

    public function unpublish(string $id, ExamResultService $results): void
    {
        $this->resetErrorBag();
        $results->unpublish(Auth::user(), ExamGrade::where('event_id', $this->eventId)->findOrFail($id));
        session()->flash('status', __('Liste retirée. Corrigez, puis publiez de nouveau.'));
    }

    public function render(ExamService $exams, ExamResultService $results): View
    {
        $this->authorize('manage-exams');
        $event = $exams->exams()->findOrFail($this->eventId);

        return view('academy.exam-results', ['event' => $event, 'grades' => $results->sheet(Auth::user(), $event)])->title(__('Résultats du passage'));
    }
}
