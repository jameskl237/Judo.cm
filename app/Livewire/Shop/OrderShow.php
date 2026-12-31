<?php

namespace App\Livewire\Shop;

use App\Contracts\PaymentGateway;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Identity\AccessService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use App\Services\Shop\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Une commande : ses articles, son état, son paiement, son reçu et son suivi (BOU-02 à BOU-05). */
class OrderShow extends Component
{
    #[Locked]
    public string $orderId;

    public string $operator = 'mtn';

    public string $phone = '';

    /** Message facultatif du président à l'acheteur, avec le changement d'état. */
    public string $message = '';

    public function mount(string $order): void
    {
        $this->orderId = $order;
    }

    public function pay(OrderService $orders): void
    {
        $this->resetErrorBag();
        $orders->pay(Auth::user(), $this->order($orders), $this->only(['operator', 'phone']));
        $this->reset('phone');
    }

    /** Poste de développement seulement : joue le retour signé de l'agrégateur. */
    public function simulate(bool $succeeded, OrderService $orders, PaymentService $payments, PaymentGateway $gateway): void
    {
        abort_unless($gateway instanceof SimulatedGateway, 404);
        $payments->handleCallback($gateway->callback($this->order($orders)->payment ?? abort(404), $succeeded));
    }

    public function cancel(OrderService $orders): void
    {
        $orders->cancel(Auth::user(), $this->order($orders));
        session()->flash('status', __('Commande annulée.'));
    }

    /** Le président : état suivant, ou précédent pour corriger. */
    public function move(string $status, OrderService $orders): void
    {
        $this->resetErrorBag();
        $order = $orders->move(Auth::user(), $this->order($orders), OrderStatus::tryFrom($status) ?? abort(404), ['message' => $this->message]);
        $this->reset('message');
        session()->flash('status', __('Commande : :status. L’acheteur est prévenu.', ['status' => mb_strtolower($order->status->label())]));
    }

    private function order(OrderService $orders): Order
    {
        return $orders->visibleTo(Auth::user())->with(['buyer', 'club', 'lines', 'payment', 'steps'])->findOrFail($this->orderId);
    }

    public function render(OrderService $orders, AccessService $access): View
    {
        $order = $this->order($orders);
        $user = Auth::user();

        return view('shop.order-show', [
            'order' => $order,
            'payable' => $order->status === OrderStatus::Unpaid && $access->canOrder($user)
                && ($order->user_id === $user->id || in_array($order->club_id, $access->shopClubIds($user), true)),
            'manages' => $access->canManageShop($user),
            'simulated' => config('services.payments.gateway') === 'simulated',
        ])->title($order->number);
    }
}
