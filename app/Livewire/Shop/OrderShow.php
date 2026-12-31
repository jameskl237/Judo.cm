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

/** Une commande : ses articles, son état, son paiement et son reçu (BOU-02, BOU-03). */
class OrderShow extends Component
{
    #[Locked]
    public string $orderId;

    public string $operator = 'mtn';

    public string $phone = '';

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

    private function order(OrderService $orders): Order
    {
        return $orders->visibleTo(Auth::user())->with(['buyer', 'club', 'lines', 'payment'])->findOrFail($this->orderId);
    }

    public function render(OrderService $orders, AccessService $access): View
    {
        $order = $this->order($orders);
        $user = Auth::user();

        return view('shop.order-show', [
            'order' => $order,
            'payable' => $order->status === OrderStatus::Unpaid && $access->canOrder($user)
                && ($order->user_id === $user->id || in_array($order->club_id, $access->shopClubIds($user), true)),
            'simulated' => config('services.payments.gateway') === 'simulated',
        ])->title($order->number);
    }
}
