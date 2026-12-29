<?php

namespace App\Livewire\Events;

use App\Enums\EventType;
use App\Enums\FeeType;
use App\Enums\ReferenceList;
use App\Models\Event;
use App\Models\WeightCategory;
use App\Services\Events\EventService;
use App\Services\Federation\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EventForm extends Component
{
    private const FIELDS = ['type', 'title', 'region_id', 'city', 'venue', 'starts_on', 'ends_on', 'entry_deadline', 'min_grade_id', 'entry_fee', 'description', 'competition_level_id', 'categories'];

    #[Locked]
    public ?string $eventId = null;

    public string $type = 'competition';

    public string $title = '';

    public string $region_id = '';

    public string $city = '';

    public string $venue = '';

    public string $starts_on = '';

    public string $ends_on = '';

    public string $entry_deadline = '';

    public string $min_grade_id = '';

    public string $entry_fee = '';

    public string $description = '';

    public string $competition_level_id = '';

    /** @var list<string> */
    public array $categories = [];

    /** Le tarif des paramètres est proposé pour une nouvelle compétition. */
    public function updatedType(SettingsService $settings): void
    {
        if ($this->eventId === null) {
            $this->entry_fee = $this->type === EventType::Competition->value ? $this->defaultFee($settings) : '';
        }
    }

    private function defaultFee(SettingsService $settings): string
    {
        return (string) $settings->currentSeason()?->fees()->where(['type' => FeeType::CompetitionEntry, 'active' => true])->where('amount', '>', 0)->value('amount');
    }

    public function mount(SettingsService $settings, ?Event $event = null): void
    {
        $this->entry_fee = $this->defaultFee($settings);

        if ($event?->exists) {
            $this->eventId = $event->id;
            $this->fill([
                ...array_map(strval(...), $event->only(['title', 'region_id', 'city', 'venue', 'min_grade_id', 'entry_fee', 'description', 'competition_level_id'])),
                'type' => $event->type->value, 'starts_on' => $event->starts_on->toDateString(), 'ends_on' => $event->ends_on->toDateString(),
                'entry_deadline' => (string) $event->entry_deadline?->toDateString(),
                'categories' => $event->categories()->pluck('weight_category_id')->all(),
            ]);
        }
    }

    public function submit(EventService $events): void
    {
        $this->resetErrorBag();
        $input = $this->only(self::FIELDS);
        $event = $this->eventId
            ? $events->update(Auth::user(), Event::findOrFail($this->eventId), $input)
            : $events->create(Auth::user(), $input);

        session()->flash('status', $this->eventId ? __('Événement enregistré.') : __('Brouillon créé. Publiez-le quand il est prêt.'));
        $this->redirectRoute('events.show', $event);
    }

    public function render(SettingsService $settings): View
    {
        $this->authorize('manage-events');
        $event = $this->eventId ? Event::findOrFail($this->eventId) : null;
        $kept = $event ? $event->categories()->pluck('weight_category_id')->all() : [];

        return view('events.event-form', [
            'event' => $event,
            'types' => EventType::cases(),
            'regions' => $settings->entries(ReferenceList::Regions)->filter(fn ($region) => $region->active || $region->id === $event?->region_id),
            'grades' => $settings->entries(ReferenceList::Grades)->filter(fn ($grade) => $grade->active || $grade->id === $event?->min_grade_id),
            'levels' => $settings->entries(ReferenceList::CompetitionLevels)->filter(fn ($level) => $level->active || $level->id === $event?->competition_level_id),
            'weights' => WeightCategory::with('ageCategory')->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $kept))
                ->orderBy('position')->orderBy('id')->get()->sortBy('ageCategory.position')
                ->groupBy([fn ($weight) => __($weight->ageCategory->name), fn ($weight) => $weight->sex->label()]),
        ])->title($event ? __('Modifier un événement') : __('Nouvel événement'));
    }
}
