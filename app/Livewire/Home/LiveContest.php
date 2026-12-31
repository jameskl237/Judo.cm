<?php

namespace App\Livewire\Home;

use App\Services\Competition\SpotlightService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Accueil : le combat à la une, en grand tableau ou en résumé. resources/js/live.js suit le score, la page cherche le combat suivant. */
class LiveContest extends Component
{
    #[Locked]
    public bool $summary = false;

    public function render(SpotlightService $spotlight): View
    {
        $featured = $spotlight->contest();

        return view($this->summary ? 'home.live-summary' : 'home.live-board', [
            'featured' => $featured,
            'next' => $featured ? null : $spotlight->next(1)->first(),
        ]);
    }
}
