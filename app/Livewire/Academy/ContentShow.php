<?php

namespace App\Livewire\Academy;

use App\Models\LearningContent;
use App\Services\Academy\ContentService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Un contenu technique : lu par tous une fois publié, relu avant par le staff technique (ACA-03). */
#[Layout('layouts.public')]
class ContentShow extends Component
{
    #[Locked]
    public string $contentId;

    public bool $returning = false;

    public string $reason = '';

    public function mount(string $content): void
    {
        $this->contentId = $content;
    }

    public function askReturn(): void
    {
        $this->resetErrorBag();
        $this->returning = ! $this->returning;
    }

    public function publish(ContentService $contents): void
    {
        $this->resetErrorBag();
        $contents->publish(Auth::user() ?? abort(403), LearningContent::findOrFail($this->contentId));
        session()->flash('status', __('Contenu publié. Tout le monde peut le voir.'));
    }

    public function sendBack(ContentService $contents): void
    {
        $this->resetErrorBag();
        $contents->sendBack(Auth::user() ?? abort(403), LearningContent::findOrFail($this->contentId), $this->reason);
        session()->flash('status', __('Contenu renvoyé à son auteur.'));
        $this->redirectRoute('academy.manage', ['vue' => 'a-valider']);
    }

    public function render(ContentService $contents): View
    {
        $content = LearningContent::with(['author', 'grade'])->findOrFail($this->contentId);
        abort_unless($contents->canSee(Auth::user(), $content), 404);

        return view('academy.content-show', [
            'content' => $content, 'canReview' => $contents->canReview(Auth::user(), $content), 'isAuthor' => $content->author_id === Auth::id(),
        ])->title($content->title);
    }
}
