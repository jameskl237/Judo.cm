<?php

namespace App\Livewire\Shop;

use App\Enums\OrderStatus;
use App\Services\Identity\AccessService;
use App\Services\Shop\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Mes commandes et celles de mon club ; toutes pour la fédération, par état (BOU-02, BOU-05). */
#[Title('Commandes')]
class Orders extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'etat')]
    public string $status = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function filter(string $status): void
    {
        $this->status = $status;
        $this->resetPage();
    }

    public function render(OrderService $orders, AccessService $access): View
    {
        $this->authorize('view-orders');

        $all = $access->canViewOrders(Auth::user());
        $found = $orders->search(Auth::user(), $all ? $this->search : '');
        $counts = $all ? $found->clone()->reorder()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status') : collect();

        return view('shop.orders', [
            'orders' => $found->when($all && OrderStatus::tryFrom($this->status), fn ($query) => $query->where('status', $this->status))->with(['buyer', 'club', 'lines'])->paginate(15),
            'all' => $all,
            'tabs' => ['' => [__('Toutes'), null], ...collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $status): array => [$status->value => [$status->label(), $counts[$status->value] ?? 0]])],
        ]);
    }
}
