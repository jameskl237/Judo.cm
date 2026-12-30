<?php

namespace App\Livewire\Media;

use App\Models\ContestVideo;
use App\Services\Media\ContestVideoService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Vidéo d'un combat, avec son résultat et les deux athlètes (VID-06), ouverte à tous. La fédération la retire sur demande (VID-10). */
#[Layout('layouts.public')]
class VideoShow extends Component
{
    #[Locked]
    public string $videoId;

    public bool $withdrawing = false;

    public string $reason = '';

    public function mount(string $video): void
    {
        $this->videoId = $video;
    }

    public function askWithdraw(): void
    {
        $this->resetErrorBag();
        $this->withdrawing = ! $this->withdrawing;
    }

    public function withdraw(ContestVideoService $videos): void
    {
        $this->resetErrorBag();
        $videos->withdraw(Auth::user() ?? abort(403), ContestVideo::findOrFail($this->videoId), $this->reason);
        $this->reset('withdrawing', 'reason');
        session()->flash('status', __('Vidéo retirée. Le public ne la voit plus.'));
    }

    public function restore(ContestVideoService $videos): void
    {
        $this->resetErrorBag();

        if ($videos->restore(Auth::user() ?? abort(403), ContestVideo::findOrFail($this->videoId))) {
            session()->flash('status', __('Vidéo remise en ligne.'));

            return;
        }

        session()->flash('status', __('Le staff peut de nouveau ajouter la vidéo de ce combat.'));
        $this->redirectRoute('videos', ['retirees' => 1]);
    }

    public function render(ContestVideoService $videos): View
    {
        // Une vidéo retirée n'existe plus que pour la fédération.
        $video = $videos->published()->find($this->videoId) ?? (Gate::allows('withdraw-videos') ? $videos->withdrawn(Auth::user())->findOrFail($this->videoId) : abort(404));
        $contest = $video->contest;

        return view('media.video-show', ['video' => $video, 'contest' => $contest, 'event' => $contest->draw->event])
            ->title(__(':white contre :blue', ['white' => $contest->white->person_name, 'blue' => $contest->blue->person_name]));
    }
}
