<?php

namespace App\Livewire\Academy;

use App\Models\ExamVideo;
use App\Services\Academy\ExamService;
use App\Services\Academy\ExamVideoService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Le staff ajoute et supprime les vidéos d'un passage (ACA-08). resources/js/upload.js envoie les fichiers. */
#[Title('Vidéos du passage')]
class ExamVideos extends Component
{
    #[Locked]
    public string $eventId;

    public function mount(string $event): void
    {
        $this->eventId = $event;
    }

    public function delete(string $id, ExamVideoService $videos): void
    {
        $videos->delete(Auth::user(), ExamVideo::where('event_id', $this->eventId)->findOrFail($id));
        session()->flash('status', __('Vidéo supprimée.'));
    }

    public function render(ExamService $exams, ExamVideoService $videos): View
    {
        $this->authorize('manage-exams');
        $event = $exams->exams()->findOrFail($this->eventId);

        return view('academy.exam-videos', [
            'event' => $event,
            'candidates' => $videos->filmable(Auth::user(), $event),
            'videos' => $videos->visibleTo(Auth::user())->where('event_id', $event->id)->get(),
        ]);
    }
}
