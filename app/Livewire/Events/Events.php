<?php

namespace App\Livewire\Events;

use App\Enums\EventType;
use App\Enums\ReferenceList;
use App\Services\Events\EntryService;
use App\Services\Events\EventService;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Espace de gestion : la fédération voit aussi les brouillons, un club voit ses propres engagements. */
#[Title('Événements')]
class Events extends Component
{
    use WithPagination;

    #[Url(as: 'periode')]
    public string $period = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $region = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function filter(string $period): void
    {
        $this->period = $period;
        $this->resetPage();
    }

    public function render(EventService $events, EntryService $entries, SettingsService $settings): View
    {
        $this->authorize('manage-entries');
        $actor = Auth::user();
        $visible = fn (): Builder => $events->visibleTo($actor)
            ->when(EventType::tryFrom($this->type), fn ($query, $type) => $query->where('type', $type))
            ->when($this->region !== '', fn ($query) => $query->where('region_id', $this->region));
        $past = $this->period === 'passes';
        $upcoming = $visible()->upcoming()->count();

        return view('events.events', [
            'events' => ($past ? $visible()->whereNotIn('id', $visible()->upcoming()->select('id'))->orderByDesc('starts_on') : $visible()->upcoming()->orderBy('starts_on'))
                ->withCount(['activeEntries' => fn ($query) => $query->whereIn('id', $entries->visibleTo($actor)->select('id'))])
                ->orderBy('id')->paginate(15),
            'counts' => ['' => $upcoming, 'passes' => $visible()->count() - $upcoming],
            'types' => EventType::cases(),
            'regions' => $settings->entries(ReferenceList::Regions),
        ]);
    }
}
