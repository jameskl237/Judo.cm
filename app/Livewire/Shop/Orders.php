<?php

namespace App\Livewire\Shop;

use App\Services\Identity\AccessService;
use App\Services\Shop\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** Mes commandes et celles de mon club ; toutes pour la fédération (BOU-02). */
#[Title('Commandes')]
class Orders extends Component
{
    use WithPagination;

    public function render(OrderService $orders, AccessService $access): View
    {
        $this->authorize('view-orders');

        return view('shop.orders', [
            'orders' => $orders->visibleTo(Auth::user())->with(['buyer', 'club', 'lines'])->paginate(15),
            'all' => $access->canViewOrders(Auth::user()),
        ]);
    }
}
