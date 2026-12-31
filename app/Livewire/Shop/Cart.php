<?php

namespace App\Livewire\Shop;

use App\Models\Club;
use App\Services\Identity\AccessService;
use App\Services\Shop\OrderService;
use App\Services\Shop\ShoppingCart;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Le panier : ouvert à tous, mais il faut un compte pour commander (BOU-02). */
#[Layout('layouts.public')]
#[Title('Panier')]
class Cart extends Component
{
    public string $club_id = '';

    public string $note = '';

    public function mount(ShoppingCart $cart): void
    {
        if ($cart->refresh()) {
            $this->addError('cart', __('Un article n\'est plus en vente : il a été retiré du panier.'));
        }
    }

    public function change(string $variantId, int $quantity, ShoppingCart $cart): void
    {
        $cart->set($variantId, max(0, $quantity));
    }

    /** Après la connexion ou l'inscription, l'acheteur retrouve son panier. */
    public function identify(string $page): void
    {
        abort_unless(in_array($page, ['login', 'register'], true), 404);
        redirect()->setIntendedUrl(route('shop.cart'));
        $this->redirectRoute($page);
    }

    public function order(OrderService $orders, ShoppingCart $cart, int $total): void
    {
        $this->resetErrorBag();
        $order = $orders->place(Auth::user() ?? abort(401), $cart, ['club_id' => $this->club_id, 'note' => $this->note, 'total' => $total]);
        session()->flash('status', __('Commande enregistrée. Il reste à la payer.'));
        $this->redirectRoute('orders.show', $order);
    }

    public function render(ShoppingCart $cart, AccessService $access): View
    {
        $user = Auth::user();
        $items = $cart->items();
        $variants = $cart->variants();

        return view('shop.cart', [
            'variants' => $variants,
            'items' => $items,
            'total' => (int) $variants->sum(fn ($variant): int => $variant->price * $items[$variant->id]),
            'canOrder' => $user !== null && $access->canOrder($user),
            'clubs' => $user ? Club::whereKey($access->shopClubIds($user))->orderBy('name')->get() : collect(),
        ]);
    }
}
