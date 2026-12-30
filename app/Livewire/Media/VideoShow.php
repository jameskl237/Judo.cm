<?php

namespace App\Livewire\Media;

use App\Services\Media\ContestVideoService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Vidéo d'un combat, avec son résultat et les deux athlètes (VID-06), ouverte à tous. */
#[Layout('layouts.public')]
class VideoShow extends Component
{
    #[Locked]
    public string $videoId;

    public function mount(string $video): void
    {
        $this->videoId = $video;
    }

    public function render(ContestVideoService $videos): View
    {
        $video = $videos->published()->findOrFail($this->videoId);
        $contest = $video->contest;

        return view('media.video-show', ['video' => $video, 'contest' => $contest, 'event' => $contest->draw->event])
            ->title(__(':white contre :blue', ['white' => $contest->white->person_name, 'blue' => $contest->blue->person_name]));
    }
}
