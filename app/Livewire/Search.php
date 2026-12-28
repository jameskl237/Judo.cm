<?php

namespace App\Livewire;

use App\Models\Athlete;
use App\Models\Club;
use App\Models\Event;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Recherche publique d'un athlète, d'un club ou d'une compétition (ATH-10). */
#[Layout('layouts.public')]
#[Title('Rechercher')]
class Search extends Component
{
    private const LIMIT = 8;

    #[Url(as: 'q')]
    public string $search = '';

    public function render(): View
    {
        $term = Str::squish($this->search);

        return view('search', [
            'ready' => $ready = Str::length($term) >= 2,
            'athletes' => $ready ? Athlete::with(['club', 'grade'])->search($term)->orderBy('last_name')->orderBy('first_name')->limit(self::LIMIT)->get() : collect(),
            'clubs' => $ready ? Club::with('region')->where('active', true)->search($term)->orderBy('name')->limit(self::LIMIT)->get() : collect(),
            'events' => $ready ? Event::public()->search($term)->orderByDesc('starts_on')->limit(self::LIMIT)->get() : collect(),
        ]);
    }
}
