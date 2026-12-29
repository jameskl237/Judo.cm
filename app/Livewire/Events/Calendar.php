<?php

namespace App\Livewire\Events;

use App\Enums\EventType;
use App\Enums\ReferenceList;
use App\Models\Event;
use App\Models\EventCategory;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Calendrier public, filtrable par type, région et catégorie (EVT-02). */
#[Layout('layouts.public')]
#[Title('Calendrier')]
class Calendar extends Component
{
    use WithPagination;

    #[Url(as: 'periode')]
    public string $period = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $region = '';

    #[Url(as: 'categorie')]
    public string $category = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function filter(string $period): void
    {
        $this->period = $period;
        $this->resetPage();
    }

    public function render(SettingsService $settings): View
    {
        $past = $this->period === 'passes';
        $events = Event::public()->with('region')
            ->when(EventType::tryFrom($this->type), fn ($query, $type) => $query->where('type', $type))
            ->when($this->region !== '', fn ($query) => $query->where('region_id', $this->region))
            ->when($this->category !== '', fn ($query) => $query->whereRelation('categories', 'age_name', $this->category));

        return view('events.calendar', [
            'events' => ($past ? $events->where('ends_on', '<', Event::today())->orderByDesc('starts_on') : $events->upcoming()->orderBy('starts_on'))
                ->orderBy('id')->paginate(20),
            'types' => EventType::cases(),
            'regions' => $settings->entries(ReferenceList::Regions, onlyActive: true),
            'categories' => EventCategory::whereIn('event_id', Event::public()->select('id'))->distinct()->orderBy('age_name')->pluck('age_name')->mapWithKeys(fn (string $name): array => [$name => __($name)]),
        ]);
    }
}
