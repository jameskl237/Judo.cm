<?php

namespace App\Livewire\Academy;

use App\Services\Academy\ExamVideoService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Une vidéo d'un passage de DAN : publique pour un admis, réservée au dossier sinon (ACA-08). */
#[Layout('layouts.public')]
class ExamVideoShow extends Component
{
    #[Locked]
    public string $videoId;

    public function mount(string $video): void
    {
        $this->videoId = $video;
    }

    public function delete(ExamVideoService $videos): void
    {
        $video = $videos->visibleTo(Auth::user())->findOrFail($this->videoId);
        $videos->delete(Auth::user() ?? abort(403), $video);
        $this->redirectRoute('calendar.show', $video->event_id);
    }

    public function render(ExamVideoService $videos): View
    {
        $video = $videos->visibleTo(Auth::user())->findOrFail($this->videoId);

        return view('academy.exam-video-show', ['video' => $video, 'canDelete' => $videos->canDelete(Auth::user())])->title($video->label);
    }
}
