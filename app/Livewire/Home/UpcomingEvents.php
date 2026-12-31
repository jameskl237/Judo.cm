<?php

namespace App\Livewire\Home;

use App\Enums\EventType;
use App\Models\Event;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Accueil : les prochains événements, par type. Le calendrier complet a sa propre page. */
class UpcomingEvents extends Component
{
    private const LIMIT = 6;

    public string $type = '';

    public function render(): View
    {
        return view('home.upcoming-events', [
            'types' => EventType::cases(),
            'events' => Event::public()->upcoming()->when(EventType::tryFrom($this->type), fn ($query, EventType $type) => $query->where('type', $type))
                ->orderBy('starts_on')->orderBy('id')->limit(self::LIMIT)->get(),
        ]);
    }
}
