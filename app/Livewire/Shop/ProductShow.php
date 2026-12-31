<?php

namespace App\Livewire\Shop;

use App\Services\Shop\ProductService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Un produit : ses photos, ses tailles, ses couleurs et ses prix (BOU-01). */
class ProductShow extends Component
{
    #[Locked]
    public string $productId;

    public function mount(string $product): void
    {
        $this->productId = $product;
    }

    public function render(ProductService $products): View
    {
        $this->authorize('view-shop');
        $product = $products->visibleTo(Auth::user())->findOrFail($this->productId);

        return view('shop.product-show', ['product' => $product])->title($product->name);
    }
}
