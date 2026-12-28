<?php

namespace App\Livewire\Events;

use App\Services\Events\DesignationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Les événements à venir où ce compte est désigné. */
#[Title('Mes désignations')]
class Designations extends Component
{
    public function render(DesignationService $designations): View
    {
        $this->authorize('view-designations');

        return view('events.designations', ['designations' => $designations->of(Auth::user())]);
    }
}
