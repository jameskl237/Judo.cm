<?php

namespace App\Services\Shop;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\OrderStep;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use App\Services\Payments\PaymentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/** Commandes de la boutique, pour soi ou pour son club (BOU-02), leur paiement (BOU-03) et leur suivi (BOU-04, BOU-05). */
class OrderService
{
    /** Au-delà, l'opérateur refuserait de toute façon ; la fédération s'en occupe directement. */
    private const MAX_AMOUNT = 100_000_000;

    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private NotificationService $notifications,
        private PaymentService $payments,
        private StockService $stock,
    ) {}

    /** Les siennes et celles de ses clubs ; toutes pour la fédération. @return Builder<Order> */
    public function visibleTo(User $actor): Builder
    {
        return Order::query()
            ->unless($this->access->canViewOrders($actor), fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('user_id', $actor->id)->orWhereIn('club_id', $this->access->shopClubIds($actor))))
            ->latest()->latest('id');
    }

    /** @return Builder<Order> */
    public function search(User $actor, string $term = ''): Builder
    {
        $term = Str::squish($term);

        return $this->visibleTo($actor)->when($term !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where('number', 'like', $like)->orWhereRelation('club', 'name', 'like', $like)->orWhereHas('buyer', function (Builder $query) use ($term) {
                foreach (explode(' ', $term) as $word) {
                    $query->whereAny(['last_name', 'first_name'], 'like', '%'.addcslashes($word, '%_\\').'%');
                }
            });
        }));
    }

    /**
     * Commande le contenu du panier, puis le vide.
     *
     * @param  array<string, mixed>  $input  club_id (vide : pour soi), note et total
     */
    public function place(User $actor, ShoppingCart $cart, array $input): Order
    {
        $clubId = ($input['club_id'] ?? '') ?: null;
        $this->authorizeOrder($actor, $clubId);

        if ($cart->refresh()) {
            $this->refuse(__('Un article n\'est plus en vente : il a été retiré du panier. Vérifiez avant de commander.'));
        }

        $items = $cart->items();
        $order = $this->create($actor, $clubId, $cart->variants()->map(fn (ProductVariant $variant): array => ['variant' => $variant, 'quantity' => $items[$variant->id]])->all(), $input);
        $cart->clear();

        return $order;
    }

    /**
     * @param  list<array{variant: ProductVariant, quantity: int, entry_id?: string, printed?: string}>  $lines  articles en vente, vérifiés par l'appelant
     * @param  array<string, mixed>  $input  note, et total : le montant affiché à l'acheteur
     */
    public function create(User $actor, ?string $clubId, array $lines, array $input): Order
    {
        $this->authorizeOrder($actor, $clubId);
        $data = Validator::make($input, ['note' => ['nullable', 'string', 'max:500'], 'total' => ['required', 'integer']], attributes: ['note' => __('message')])->validate();
        $amount = (int) array_sum(array_map(fn (array $line): int => $line['variant']->price * $line['quantity'], $lines));

        if ($lines === []) {
            $this->refuse(__('Votre panier est vide.'));
        }
        if ($amount !== (int) $data['total']) {
            $this->refuse(__('Un prix vient de changer. Vérifiez le nouveau total avant de commander.'));
        }
        if ($amount > self::MAX_AMOUNT) {
            $this->refuse(__('Cette commande est trop importante pour un paiement en ligne. Contactez la fédération.'));
        }

        $this->stock->check($lines, 'cart');

        // Un seul numéro de commande à la fois.
        return Cache::lock('shop-orders', 10)->block(5, fn (): Order => DB::transaction(function () use ($actor, $clubId, $data, $lines, $amount): Order {
            $order = (new Order)->forceFill([
                'number' => $this->nextNumber(), 'user_id' => $actor->id, 'club_id' => $clubId, 'amount' => $amount,
                'status' => OrderStatus::Unpaid, 'note' => $data['note'] ?? null,
            ]);
            $order->save();
            foreach ($lines as $line) {
                (new OrderLine)->forceFill([
                    'order_id' => $order->id, 'product_variant_id' => $line['variant']->id, 'name' => $line['variant']->product->name,
                    'variant' => $line['variant']->label, 'price' => $line['variant']->price, 'quantity' => $line['quantity'],
                    'entry_id' => $line['entry_id'] ?? null, 'printed' => $line['printed'] ?? null,
                ])->save();
            }
            $this->audit->record('boutique.commande', $actor, $order, ['montant' => $amount]);

            return $order;
        }));
    }

    /** @param array<string, mixed> $input operator et phone */
    public function pay(User $actor, Order $order, #[SensitiveParameter] array $input): Payment
    {
        $this->authorize($actor, $order);
        // Commander ne réserve rien : le stock a pu partir depuis.
        $this->stock->check($order->lines()->with('productVariant.product')->get()->map(fn (OrderLine $line): array => ['variant' => $line->productVariant, 'quantity' => $line->quantity]), 'payment');

        return $this->payments->start($actor, $order, $input);
    }

    /** Tant qu'elle n'est pas payée. */
    public function cancel(User $actor, Order $order): void
    {
        $this->authorize($actor, $order);

        DB::transaction(function () use ($actor, $order) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if ($order->status !== OrderStatus::Unpaid) {
                $this->refuse(__('Cette commande ne s\'annule plus.'), 'payment');
            }
            if ($order->payment?->isWaiting()) {
                $this->refuse(__('Un paiement est déjà en cours. Répondez à la demande reçue sur le téléphone.'), 'payment');
            }

            $order->forceFill(['status' => OrderStatus::Cancelled])->save();
            $this->audit->record('boutique.commande_annulee', $actor, $order);
        });
    }

    /** Appelé par le retour signé de l'opérateur, dans sa transaction. */
    public function markAsPaid(Order $order): void
    {
        $order = Order::lockForUpdate()->findOrFail($order->id);

        // Payée deux fois : l'argent en trop se rend à la main.
        if ($order->paid_at !== null) {
            $this->audit->record('boutique.commande_a_rembourser', null, $order, ['montant' => $order->amount]);
            $this->notifications->toShopManagers($this->alert($order, Phrase::of('Commande payée deux fois, à rembourser')));

            return;
        }

        // Une réponse tardive rouvre une commande annulée : l'acheteur a payé.
        $order->forceFill(['status' => OrderStatus::Paid, 'paid_at' => now()])->save();
        $missing = $this->stock->take($order);
        $this->audit->record('boutique.commande_payee', null, $order, array_filter(['montant' => $order->amount, 'manquants' => $missing]));
        $this->notifications->toOrderOwners($order, $this->alert($order, Phrase::of('Commande payée')));
        $this->notifications->toShopManagers($this->alert($order, Phrase::of('Commande à préparer')));

        if ($missing !== []) {
            $this->notifications->toShopManagers($this->alert($order, Phrase::of('Stock insuffisant pour une commande payée'), $order->number.' · '.implode(', ', $missing)));
        }
    }

    /**
     * Le président fait avancer une commande payée, un état à la fois, ou revient d'un état après une erreur (BOU-05).
     *
     * @param  array<string, mixed>  $input  message, facultatif : par exemple où retirer la commande
     */
    public function move(User $actor, Order $order, OrderStatus $status, array $input = []): Order
    {
        throw_unless($this->access->canManageShop($actor), AuthorizationException::class, __('Les commandes sont traitées par le président de la fédération.'));
        $message = Validator::make($input, ['message' => ['nullable', 'string', 'max:300']], attributes: ['message' => __('message')])->validate()['message'] ?? null;

        return DB::transaction(function () use ($actor, $order, $status, $message): Order {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if (! in_array($status, [$order->status->next(), $order->status->previous()], true)) {
                $this->refuse(__('L\'état de cette commande a déjà changé. Vérifiez avant de continuer.'), 'status');
            }

            $order->forceFill(['status' => $status])->save();
            (new OrderStep)->forceFill(['order_id' => $order->id, 'user_id' => $actor->id, 'status' => $status, 'message' => $message])->save();
            $this->audit->record('boutique.commande_etat', $actor, $order, ['etat' => $status->value]);
            $title = match ($status) {
                OrderStatus::Preparing => Phrase::of('Commande en préparation'),
                OrderStatus::Ready => Phrase::of('Commande prête'),
                OrderStatus::Delivered => Phrase::of('Commande livrée'),
                default => Phrase::of('Commande de nouveau en attente de préparation'),
            };
            $this->notifications->toOrderOwners($order, $this->alert($order, $title, implode(' · ', array_filter([$order->number, $message]))));

            return $order;
        });
    }

    private function alert(Order $order, Phrase $title, ?string $body = null): InAppNotification
    {
        return new InAppNotification($title, $body ?? $order->number.' · '.($order->club->name ?? $order->buyer->full_name), 'bag', route('orders.show', $order, absolute: false));
    }

    private function authorizeOrder(User $actor, ?string $clubId): void
    {
        throw_unless($this->access->canOrder($actor), AuthorizationException::class, __('Ce compte consulte la boutique sans pouvoir acheter. Utilisez un compte client.'));
        throw_if($clubId !== null && ! in_array($clubId, $this->access->shopClubIds($actor), true), AuthorizationException::class, __('Vous ne commandez que pour votre club.'));
    }

    /** L'acheteur, ou un responsable du club ; la fédération suit sans payer à leur place. */
    private function authorize(User $actor, Order $order): void
    {
        throw_unless($this->access->canOrder($actor) && ($order->user_id === $actor->id || in_array($order->club_id, $this->access->shopClubIds($actor), true)),
            AuthorizationException::class, __('Cette commande appartient à un autre compte.'));
    }

    private function nextNumber(): string
    {
        $prefix = 'CMD-'.today()->year.'-';
        $last = Order::where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');

        return $prefix.sprintf('%05d', $last ? (int) substr($last, strlen($prefix)) + 1 : 1);
    }

    private function refuse(string $message, string $field = 'cart'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
