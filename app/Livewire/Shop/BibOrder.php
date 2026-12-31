<?php

namespace App\Livewire\Shop;

use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\ProductVariant;
use App\Services\Events\EventService;
use App\Services\Identity\AccessService;
use App\Services\Shop\BibOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Le responsable commande les dossards de ses athlètes engagés (BOU-06). */
#[Title('Commander les dossards')]
class BibOrder extends Component
{
    #[Locked]
    public string $eventId;

    public string $club_id = '';

    /** @var list<string> modèles choisis */
    public array $models = [];

    /** @var list<string> engagements choisis */
    public array $chosen = [];

    /** @var array<string, string> engagement => nom à imprimer */
    public array $printed = [];

    public string $note = '';

    public function mount(string $event, AccessService $access, BibOrderService $bibs): void
    {
        $this->eventId = $event;
        $this->club_id = $access->shopClubIds(Auth::user())[0] ?? abort(403);
        $models = $bibs->models();
        $this->models = $models->count() === 1 ? $models->modelKeys() : [];
        $this->choose($bibs);
    }

    public function updatedClubId(BibOrderService $bibs): void
    {
        $this->choose($bibs);
    }

    /** Tous les athlètes, sauf ceux qui ont déjà un dossard. */
    private function choose(BibOrderService $bibs): void
    {
        $entries = $bibs->entries(Auth::user(), $this->event(), $this->club_id);
        $this->chosen = array_values(array_diff($entries->modelKeys(), $bibs->ordered($entries)));
        $this->printed = $entries->mapWithKeys(fn (Entry $entry): array => [$entry->id => mb_substr(mb_strtoupper($entry->athlete->last_name), 0, 30)])->all();
    }

    public function order(BibOrderService $bibs, int $total): void
    {
        $this->resetErrorBag();
        $order = $bibs->place(Auth::user(), $this->event(), $this->club_id, [
            'models' => $this->models, 'printed' => array_map(trim(...), array_intersect_key($this->printed, array_flip($this->chosen))), 'note' => $this->note, 'total' => $total,
        ]);
        session()->flash('status', __('Commande enregistrée. Il reste à la payer.'));
        $this->redirectRoute('orders.show', $order);
    }

    private function event(): Event
    {
        return app(EventService::class)->visibleTo(Auth::user())->findOrFail($this->eventId);
    }

    public function render(BibOrderService $bibs, AccessService $access): View
    {
        $event = $this->event();
        $entries = $bibs->entries(Auth::user(), $event, $this->club_id);
        $models = $bibs->models();

        return view('shop.bib-order', [
            'event' => $event,
            'open' => $bibs->isOpen($event),
            'clubs' => Club::whereKey($access->shopClubIds(Auth::user()))->orderBy('name')->get(),
            'entries' => $entries,
            'ordered' => $bibs->ordered($entries),
            'variants' => $models,
            'count' => $count = count(array_intersect($entries->modelKeys(), $this->chosen)),
            'total' => $count * (int) $models->whereIn('id', $this->models)->sum(fn (ProductVariant $variant): int => $variant->price),
        ]);
    }
}
