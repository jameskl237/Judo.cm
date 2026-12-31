<?php

namespace App\Livewire\Shop;

use App\Services\Shop\ProductService;
use App\Services\Shop\ShoppingCart;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Un produit, ses choix et leurs prix, à mettre dans le panier sans compte (BOU-01, BOU-02). */
#[Layout('layouts.public')]
class ProductShow extends Component
{
    #[Locked]
    public string $productId;

    public string $variant = '';

    public string $quantity = '1';

    public function mount(string $product): void
    {
        $this->productId = $product;
    }

    public function add(ProductService $products, ShoppingCart $cart): void
    {
        $onSale = $products->visibleTo(Auth::user())->findOrFail($this->productId)->variants->where('on_sale', true);
        $this->variant = $this->variant === '' && $onSale->count() === 1 ? $onSale->first()->id : $this->variant;
        $this->validate([
            'variant' => ['required', 'in:'.$onSale->pluck('id')->implode(',')], 'quantity' => ['required', 'integer', 'min:1', 'max:'.ShoppingCart::MAX_QUANTITY],
        ], ['variant.required' => __('Choisissez un modèle.'), 'variant.in' => __('Cet article n\'est plus en vente.')], ['quantity' => __('quantité')]);

        $cart->add($this->variant, (int) $this->quantity);
        $this->quantity = '1';
        session()->flash('status', __('Ajouté au panier.'));
    }

    public function render(ProductService $products): View
    {
        $product = $products->visibleTo(Auth::user())->findOrFail($this->productId);

        return view('shop.product-show', ['product' => $product, 'onSale' => $product->variants->where('on_sale', true)])->title($product->name);
    }
}
