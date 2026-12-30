<?php

namespace App\Livewire\Academy;

use App\Services\Academy\ContentService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Les contenus de l'auteur, et ceux qui attendent le staff technique (ACA-01, ACA-03). */
#[Title('Contenus techniques')]
class ManageContents extends Component
{
    use WithPagination;

    /** « mes-contenus » ou « a-valider ». */
    #[Url(as: 'vue')]
    public string $tab = '';

    public function show(string $tab): void
    {
        $this->tab = $tab;
        $this->resetPage();
    }

    public function render(ContentService $contents): View
    {
        $reviews = Gate::allows('review-contents');
        $waiting = $reviews ? $contents->toReview(Auth::user())->count() : 0;
        $this->tab = ! $reviews ? 'mes-contenus' : (in_array($this->tab, ['mes-contenus', 'a-valider'], true) ? $this->tab : ($waiting ? 'a-valider' : 'mes-contenus'));

        return view('academy.manage-contents', [
            'contents' => ($this->tab === 'a-valider' ? $contents->toReview(Auth::user()) : $contents->own(Auth::user()))->paginate(15),
            'tabs' => $reviews ? ['a-valider' => [__('À valider'), $waiting], 'mes-contenus' => [__('Mes contenus'), $contents->own(Auth::user())->count()]] : [],
        ]);
    }
}
