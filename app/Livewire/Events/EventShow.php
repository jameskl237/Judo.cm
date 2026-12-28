<?php

namespace App\Livewire\Events;

use App\Enums\EntryStatus;
use App\Models\Entry;
use App\Models\Event;
use App\Services\Events\EntryService;
use App\Services\Events\EventService;
use App\Services\Federation\CsvExport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Fiche de gestion d'un événement et de ses engagements. */
class EventShow extends Component
{
    use WithPagination;

    #[Locked]
    public string $eventId;

    #[Url(as: 'statut')]
    public string $status = '';

    #[Url(as: 'categorie')]
    public string $category = '';

    /** @var list<string> */
    public array $selected = [];

    public ?string $refusing = null;

    public string $reason = '';

    public bool $cancelling = false;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    public function updated(string $property): void
    {
        if ($property === 'category') {
            $this->filter($this->status);
        }
    }

    public function filter(string $status): void
    {
        $this->status = $status;
        $this->reset('selected', 'refusing', 'reason');
        $this->resetPage();
    }

    public function publish(EventService $events): void
    {
        $this->run(fn () => $events->publish(Auth::user(), $this->event()), 'Événement publié dans le calendrier.');
    }

    public function askCancel(): void
    {
        $this->reset('refusing', 'reason');
        $this->cancelling = ! $this->cancelling;
    }

    public function cancel(EventService $events): void
    {
        $this->run(fn () => $events->cancel(Auth::user(), $this->event(), $this->reason), 'Événement annulé.');
        $this->reset('cancelling', 'reason');
    }

    public function approve(EntryService $entries): void
    {
        $this->run(fn () => $entries->approve(Auth::user(), $this->event(), $this->selected), 'Engagements validés.');
        $this->reset('selected');
    }

    public function askRefusal(string $id): void
    {
        $this->reset('cancelling', 'reason');
        $this->refusing = $id;
    }

    public function refuse(EntryService $entries): void
    {
        $this->run(fn () => $entries->refuse(Auth::user(), $this->visible($entries)->findOrFail($this->refusing), $this->reason), 'Engagement refusé.');
        $this->reset('refusing', 'reason', 'selected');
    }

    public function withdraw(string $id, EntryService $entries): void
    {
        $this->run(fn () => $entries->withdraw(Auth::user(), $this->visible($entries)->findOrFail($id)), 'Engagement retiré.');
    }

    public function publishList(EntryService $entries): void
    {
        $this->run(fn () => $entries->publishList(Auth::user(), $this->event()), 'Liste des engagés publiée.');
    }

    public function export(EntryService $entries): StreamedResponse
    {
        $this->authorize('manage-entries');
        $rows = $this->filtered($entries)->get()->map(fn ($entry): array => [
            $entry->person_name, $entry->function->label(), $entry->category?->label, $entry->club->name, $entry->status->label(), $entry->created_at->format('d/m/Y'),
        ]);

        return CsvExport::download('engagements', ['Nom', 'Fonction', 'Catégorie', 'Club', 'Statut', 'Engagé le'], $rows);
    }

    public function render(EntryService $entries): View
    {
        $this->authorize('manage-entries');
        $event = $this->event()->load(['region', 'minGrade', 'categories']);
        $counts = $this->visible($entries)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('events.event-show', [
            'event' => $event,
            'entries' => $this->filtered($entries)->paginate(30),
            'counts' => collect(EntryStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($counts[$s->value] ?? 0)]),
            'byCategory' => $this->visible($entries)->whereNotNull('event_category_id')->whereIn('status', [EntryStatus::Pending, EntryStatus::Validated])
                ->toBase()->selectRaw('event_category_id, status, count(*) as total')->groupBy('event_category_id', 'status')->get()->groupBy('event_category_id'),
            'federal' => Auth::user()->can('manage-events'),
        ])->title($event->title);
    }

    private function run(callable $action, string $message): void
    {
        $this->resetErrorBag();
        $action();
        session()->flash('status', $message);
    }

    /** Un club ne trouve pas un brouillon : 404. */
    private function event(): Event
    {
        return app(EventService::class)->visibleTo(Auth::user())->findOrFail($this->eventId);
    }

    /** @return Builder<Entry> */
    private function visible(EntryService $entries): Builder
    {
        return $entries->visibleTo(Auth::user())->where('event_id', $this->eventId);
    }

    /** @return Builder<Entry> */
    private function filtered(EntryService $entries): Builder
    {
        return $this->visible($entries)->with(['athlete', 'user', 'club.region', 'category'])
            ->when(EntryStatus::tryFrom($this->status), fn ($query, $status) => $query->where('status', $status))
            ->when($this->category !== '', fn ($query) => $query->where('event_category_id', $this->category))
            ->oldest()->orderBy('id');
    }
}
