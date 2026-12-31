<?php

namespace App\Livewire\Events;

use App\Enums\EntryStatus;
use App\Livewire\SuggestsSearch;
use App\Models\Entry;
use App\Models\Event;
use App\Services\Events\WeighInService;
use App\Services\Identity\AccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Écran de la pesée : staff désigné pour cet événement, ou fédération. */
#[Title('Pesée')]
class WeighIns extends Component
{
    use SuggestsSearch;
    use WithPagination;

    #[Locked]
    public string $eventId;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'etat')]
    public string $state = '';

    #[Url(as: 'categorie')]
    public string $category = '';

    public ?string $selectedId = null;

    public string $weight = '';

    /** Le poids saisi ne convient pas : l'écran demande une décision. */
    public bool $deciding = false;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    public function updated(string $property): void
    {
        if ($property === 'weight') {
            $this->deciding = false;
        } elseif (in_array($property, ['search', 'category'], true)) {
            $this->resetPage();
        }
    }

    public function filter(string $state): void
    {
        $this->state = $state;
        $this->resetPage();
    }

    public function select(string $id): void
    {
        $this->selectedId = $id;
        $this->reset('weight', 'deciding');
        $this->resetErrorBag();
    }

    public function record(WeighInService $weighIns): void
    {
        $this->save($weighIns);
    }

    public function change(WeighInService $weighIns): void
    {
        $this->save($weighIns, ['change' => true]);
    }

    public function refuse(WeighInService $weighIns): void
    {
        $this->save($weighIns, ['refuse' => true]);
    }

    /** @param array<string, mixed> $decision */
    private function save(WeighInService $weighIns, array $decision = []): void
    {
        $this->resetErrorBag();
        $entry = $this->entries($weighIns)->findOrFail($this->selectedId);

        try {
            $weighIn = $weighIns->record(Auth::user(), $entry, ['weight' => $this->weight, ...$decision]);
        } catch (ValidationException $e) {
            $this->deciding = array_key_exists('decision', $e->errors());

            throw $e;
        }

        session()->flash('status', "{$entry->person_name} : {$weighIn->decision->label()}".($weighIn->fee_amount ? __(', en attente du paiement des frais.') : '.'));
        $this->reset('selectedId', 'weight', 'deciding');
    }

    public function render(WeighInService $weighIns, AccessService $access): View
    {
        $event = Event::public()->with('categories')->findOrFail($this->eventId);
        abort_unless($access->canRunCompetition(Auth::user(), $event->id), 403);
        $selected = $this->selectedId ? $this->entries($weighIns)->with(['athlete', 'club', 'category', 'enteredCategory', 'weighIns.weighedBy', 'weighIns.category'])->find($this->selectedId) : null;
        $weight = (float) str_replace(',', '.', $this->weight);
        $target = $selected && $this->deciding ? $weighIns->target($event, $selected, $weight) : null;
        $paid = $selected && $weighIns->hasPaid($selected);
        [$total, $done] = [$this->entries($weighIns)->count(), $this->entries($weighIns)->has('weighIns')->count()];

        return view('events.weigh-ins', [
            'suggestions' => $this->suggestions(),
            'event' => $event,
            'open' => WeighInService::isOpen($event),
            'entries' => $this->entries($weighIns)->with(['athlete', 'club', 'category', 'weighIn'])
                ->when($this->category !== '', fn ($query) => $query->where('event_category_id', $this->category))
                ->when($this->state === 'faite', fn ($query) => $query->has('weighIns'))
                ->when($this->state === 'frais', fn ($query) => $query->where('status', EntryStatus::AwaitingPayment))
                ->when($this->state === 'attente', fn ($query) => $query->doesntHave('weighIns'))
                ->whereHas('athlete', fn ($query) => $query->search($this->search))
                ->orderBy('event_category_id')->orderBy('id')->paginate(30),
            'counts' => ['' => $total, 'attente' => $total - $done, 'faite' => $done, 'frais' => $this->entries($weighIns)->where('status', EntryStatus::AwaitingPayment)->count()],
            'selected' => $selected,
            'target' => $target,
            'fee' => $paid ? null : $event->category_change_fee,
            'accepted' => $paid || $event->category_change_fee !== null,
        ]);
    }

    /** @return Builder<Entry> */
    private function entries(WeighInService $weighIns): Builder
    {
        return $weighIns->entries(Auth::user(), Event::public()->findOrFail($this->eventId));
    }

    protected function suggest(string $term): iterable
    {
        return $this->entries(app(WeighInService::class))->with(['athlete', 'club'])
            ->when($this->category !== '', fn ($query) => $query->where('event_category_id', $this->category))
            ->whereHas('athlete', fn ($query) => $query->search($term))
            ->orderBy('id')->limit(8)->get()
            ->map(fn (Entry $entry): array => ['label' => $entry->person_name, 'hint' => $entry->club?->name]);
    }
}
