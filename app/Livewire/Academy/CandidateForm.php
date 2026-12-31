<?php

namespace App\Livewire\Academy;

use App\Models\Club;
use App\Services\Academy\CandidateService;
use App\Services\Academy\ExamService;
use App\Services\Identity\AccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Le club choisit un athlète, ou l'athlète s'inscrit lui-même ; le DAN visé suit son grade (ACA-05). */
#[Title('Inscrire un candidat')]
class CandidateForm extends Component
{
    #[Locked]
    public string $eventId;

    public string $club_id = '';

    public string $athlete_id = '';

    public string $graded_on = '';

    public bool $video_consent = false;

    public function mount(string $event, AccessService $access): void
    {
        $this->eventId = $event;
        $clubIds = $access->eventClubIds(Auth::user());
        $this->club_id = $clubIds !== null && count($clubIds) === 1 ? $clubIds[0] : '';
    }

    public function updatedClubId(): void
    {
        $this->reset('athlete_id');
        $this->resetErrorBag();
    }

    public function submit(ExamService $exams, CandidateService $candidates): void
    {
        $this->resetErrorBag();
        $candidate = $candidates->apply(Auth::user(), $exams->exams()->findOrFail($this->eventId), $this->only(['athlete_id', 'graded_on', 'video_consent']));
        session()->flash('status', $candidate->examGrade->documents()->isEmpty() ? __('Candidat inscrit.') : __('Candidat inscrit. Déposez maintenant les pièces de son dossier.'));
        $this->redirectRoute('dan.candidate', $candidate);
    }

    public function render(ExamService $exams, CandidateService $candidates, AccessService $access): View
    {
        $this->authorize('view-exams');
        $event = $exams->exams()->findOrFail($this->eventId);
        $clubIds = $access->eventClubIds(Auth::user());
        $choices = $candidates->choices(Auth::user(), $event, $this->club_id ?: null);

        if ($choices->count() === 1 && $choices[0]['problem'] === null) {
            $this->athlete_id = $choices[0]['athlete']->id;
        }

        return view('academy.candidate-form', [
            'event' => $event,
            'choices' => $choices,
            'clubs' => $clubIds !== null && count($clubIds) < 2 ? collect() : Club::where('active', true)->when($clubIds !== null, fn ($query) => $query->whereIn('id', $clubIds))->orderBy('name')->get(),
        ]);
    }
}
