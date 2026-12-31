<?php

namespace App\Services\Shop;

use App\Models\ProductVariant;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/** Panier gardé dans la session : on le remplit sans compte et il reste là après la connexion (BOU-02). */
class ShoppingCart
{
    public const MAX_QUANTITY = 100;

    private const MAX_LINES = 50;

    private const KEY = 'shop.cart';

    public function __construct(private Session $session, private StockService $stock) {}

    /** @return array<string, int> article => quantité */
    public function items(): array
    {
        return $this->session->get(self::KEY, []);
    }

    public function count(): int
    {
        return array_sum($this->items());
    }

    public function add(string $variantId, int $quantity): void
    {
        $variant = $this->onSale([$variantId])->with('product')->first()
            ?? throw ValidationException::withMessages(['variant' => __('Cet article n\'est plus en vente.')]);

        $items = $this->items();
        if (! isset($items[$variantId]) && count($items) >= self::MAX_LINES) {
            throw ValidationException::withMessages(['variant' => __('Le panier est plein : :count articles différents au plus.', ['count' => self::MAX_LINES])]);
        }

        $quantity = min(($items[$variantId] ?? 0) + $quantity, self::MAX_QUANTITY);
        $this->stock->check([['variant' => $variant, 'quantity' => $quantity]], 'variant');
        $this->set($variantId, $quantity);
    }

    /** Zéro retire l'article. */
    public function set(string $variantId, int $quantity): void
    {
        $items = $this->items();
        $items[$variantId] = min($quantity, self::MAX_QUANTITY);
        $this->session->put(self::KEY, array_filter($items, fn (int $quantity): bool => $quantity > 0));
    }

    public function clear(): void
    {
        $this->session->forget(self::KEY);
    }

    /**
     * Les articles encore en vente, au prix du jour, dans l'ordre d'ajout.
     *
     * @return Collection<int, ProductVariant>
     */
    public function variants(): Collection
    {
        $order = array_flip(array_keys($this->items()));

        return $this->onSale(array_keys($order))->with('product')->get()->sortBy(fn (ProductVariant $variant): int => $order[$variant->id])->values();
    }

    /** Retire ce qui n'est plus en vente. @return bool vrai si le panier a changé */
    public function refresh(): bool
    {
        $items = $this->items();
        $kept = array_intersect_key($items, array_flip($this->onSale(array_keys($items))->pluck('id')->all()));
        $this->session->put(self::KEY, $kept);

        return count($kept) < count($items);
    }

    /** @param list<string> $ids @return Builder<ProductVariant> */
    private function onSale(array $ids): Builder
    {
        return ProductVariant::whereKey($ids)->sellable()->whereRelation('product', 'visible', true);
    }
}
