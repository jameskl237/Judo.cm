<?php

namespace App\Livewire\Academy;

use App\Services\Academy\CandidateService;
use App\Services\Events\EntryService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Dossier d'un candidat : ses pièces, déposées par son club ou par lui-même (ACA-05). resources/js/upload.js envoie les fichiers. */
class CandidateShow extends Component
{
    #[Locked]
    public string $candidateId;

    /** Motif d'un refus, envoyé au club et au candidat. */
    public string $reason = '';

    public function mount(string $candidate): void
    {
        $this->candidateId = $candidate;
    }

    public function withdraw(CandidateService $candidates): void
    {
        $this->resetErrorBag();
        $candidates->withdraw(Auth::user(), $candidates->visibleTo(Auth::user())->findOrFail($this->candidateId));
        session()->flash('status', __('Candidature retirée. Le dossier reste prêt pour une nouvelle inscription avant la date limite.'));
    }

    public function approve(CandidateService $candidates, EntryService $entries): void
    {
        $this->resetErrorBag();
        $candidate = $candidates->visibleTo(Auth::user())->findOrFail($this->candidateId);
        $entries->approve(Auth::user(), $candidate->entry->event, [$candidate->entry_id]);
        session()->flash('status', __('Dossier validé.'));
    }

    public function refuse(CandidateService $candidates, EntryService $entries): void
    {
        $this->resetErrorBag();
        $entries->refuse(Auth::user(), $candidates->visibleTo(Auth::user())->findOrFail($this->candidateId)->entry, $this->reason);
        $this->reset('reason');
        session()->flash('status', __('Dossier refusé.'));
    }

    public function render(CandidateService $candidates): View
    {
        $this->authorize('view-exams');
        $candidate = $candidates->visibleTo(Auth::user())->findOrFail($this->candidateId);

        return view('academy.candidate-show', [
            'decides' => Gate::any(['manage-exams', 'manage-events']) && ! $candidate->entry->event->isOver(),
            'candidate' => $candidate, 'entry' => $candidate->entry, 'event' => $candidate->entry->event, 'mine' => $candidates->canEdit(Auth::user(), $candidate),
        ])->title(__('Dossier de :name', ['name' => $candidate->entry->person_name]));
    }
}
