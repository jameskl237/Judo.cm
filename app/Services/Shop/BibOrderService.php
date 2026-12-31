<?php

namespace App\Services\Shop;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\LicenceFunction;
use App\Enums\OrderStatus;
use App\Enums\ProductKind;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Identity\AccessService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Dossards commandés par un club au nom de ses athlètes engagés à une compétition (BOU-06). */
class BibOrderService
{
    public function __construct(private AccessService $access, private OrderService $orders) {}

    /** Les dossards en vente. @return Collection<int, ProductVariant> */
    public function models(): Collection
    {
        return ProductVariant::with('product')->where('available', true)
            ->whereHas('product', fn (Builder $query) => $query->where(['visible' => true, 'kind' => ProductKind::Bib]))
            ->get()->sortBy(fn (ProductVariant $variant): string => $variant->product->name.sprintf('%05d', $variant->position))->values();
    }

    /** Une compétition publiée, jusqu'à son dernier jour. */
    public function isOpen(Event $event): bool
    {
        return $event->type === EventType::Competition && $event->status === EventStatus::Published && ! $event->isOver();
    }

    /** Athlètes engagés, frais payés. @return Collection<int, Entry> */
    public function entries(User $actor, Event $event, string $clubId): Collection
    {
        $this->authorize($actor, $clubId);

        return Entry::with(['athlete', 'category'])->where(['event_id' => $event->id, 'club_id' => $clubId, 'function' => LicenceFunction::Athlete])
            ->whereIn('status', [EntryStatus::Pending, EntryStatus::Validated, EntryStatus::AwaitingPayment])->get()
            ->sortBy(fn (Entry $entry): string => $entry->athlete->last_name.' '.$entry->athlete->first_name, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Ceux qui ont déjà un dossard commandé. @param Collection<int, Entry> $entries @return list<string> */
    public function ordered(Collection $entries): array
    {
        return OrderLine::whereIn('entry_id', $entries->modelKeys())->whereRelation('order', 'status', '!=', OrderStatus::Cancelled)->distinct()->pluck('entry_id')->all();
    }

    /**
     * Un dossard de chaque modèle choisi pour chaque athlète choisi.
     *
     * @param  array<string, mixed>  $input  models : liste ; printed : engagement => nom à imprimer ; note ; total affiché
     */
    public function place(User $actor, Event $event, string $clubId, array $input): Order
    {
        $entries = $this->entries($actor, $event, $clubId)->keyBy('id');

        if (! $this->isOpen($event)) {
            throw ValidationException::withMessages(['cart' => __('Les dossards se commandent pour une compétition publiée et pas encore terminée.')]);
        }

        $data = Validator::make($input, [
            'models' => ['required', 'array', 'list'],
            'models.*' => ['distinct', 'in:'.$this->models()->pluck('id')->implode(',')],
            'printed' => ['required', 'array:'.$entries->keys()->implode(',')],
            'printed.*' => ['required', 'string', 'max:30'],
        ], [
            'models.required' => __('Choisissez au moins un modèle de dossard.'), 'models.*.in' => __('Cet article n\'est plus en vente.'),
            'printed.required' => __('Choisissez au moins un athlète.'), 'printed.array' => __('La liste des engagés a changé. Rechargez la page.'),
        ], ['printed.*' => __('nom à imprimer')])->validate();
        $lines = [];

        foreach ($entries->intersectByKeys($data['printed']) as $id => $entry) {
            foreach ($this->models()->whereIn('id', $data['models']) as $variant) {
                $lines[] = ['variant' => $variant, 'quantity' => 1, 'entry_id' => $id, 'printed' => $data['printed'][$id]];
            }
        }

        return $this->orders->create($actor, $clubId, $lines, $input);
    }

    private function authorize(User $actor, string $clubId): void
    {
        throw_unless(in_array($clubId, $this->access->shopClubIds($actor), true), AuthorizationException::class, __('Vous ne commandez que pour votre club.'));
    }
}
