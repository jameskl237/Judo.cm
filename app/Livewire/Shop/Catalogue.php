<?php

namespace App\Livewire\Shop;

use App\Services\Shop\ProductService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Le matériel vendu par la fédération, ouvert à tous (BOU-01, BOU-08). */
#[Layout('layouts.public')]
#[Title('Boutique')]
class Catalogue extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'type')]
    public string $kind = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(ProductService $products): View
    {
        return view('shop.catalogue', [
            'products' => $products->visibleTo(Auth::user(), $this->kind, $this->search)->paginate(12),
            'filtered' => $this->search !== '' || $this->kind !== '',
        ]);
    }
}
