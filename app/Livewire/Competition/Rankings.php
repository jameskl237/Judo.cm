<?php

namespace App\Livewire\Competition;

use App\Models\WeightCategory;
use App\Services\Competition\RankingService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Classement national public (ATH-05). */
#[Layout('layouts.public')]
class Rankings extends Component
{
    #[Url(as: 'categorie')]
    public string $category = '';

    public function render(RankingService $ranking): View
    {
        $categories = $ranking->categories();

        if (! $categories->contains('id', $this->category)) {
            $this->category = (string) $ranking->defaultCategory();
        }

        return view('competition.rankings', [
            'categories' => $categories->groupBy(fn (WeightCategory $category): string => __($category->ageCategory->name).' · '.$category->sex->label()),
            'rows' => $this->category === '' ? collect() : $ranking->table($this->category),
        ])->title(__('Classement national'));
    }
}
