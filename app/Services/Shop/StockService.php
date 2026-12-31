<?php

namespace App\Services\Shop;

use App\Models\Order;
use App\Models\OrderLine;
use App\Models\ProductVariant;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\NotificationService;
use Illuminate\Validation\ValidationException;

/** Stock de la boutique : il baisse quand une commande est payée, et le président est alerté d'une rupture (BOU-07). */
class StockService
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * Refuse une quantité que le stock ne couvre pas.
     *
     * @param  iterable<array{variant: ?ProductVariant, quantity: int}>  $lines  le même article peut revenir sur plusieurs lignes
     */
    public function check(iterable $lines, string $field): void
    {
        $wanted = [];

        foreach ($lines as ['variant' => $variant, 'quantity' => $quantity]) {
            if ($variant?->stock === null) {
                continue;
            }

            $wanted[$variant->id] = ($wanted[$variant->id] ?? 0) + $quantity;

            if ($wanted[$variant->id] > $variant->stock) {
                throw ValidationException::withMessages([$field => $variant->stock === 0
                    ? __('« :name » est épuisé.', ['name' => $variant->full_name])
                    : __('Stock insuffisant pour « :name » : il en reste :count.', ['name' => $variant->full_name, 'count' => $variant->stock])]);
            }
        }
    }

    /**
     * Sort du stock les articles d'une commande payée, dans la transaction du paiement.
     *
     * @return list<string> ce qui manque, si deux acheteurs ont payé les mêmes derniers articles
     */
    public function take(Order $order): array
    {
        $quantities = $order->lines->whereNotNull('product_variant_id')->groupBy('product_variant_id')->map(fn ($lines): int => (int) $lines->sum(fn (OrderLine $line): int => $line->quantity));
        $missing = [];

        foreach (ProductVariant::with('product')->whereKey($quantities->keys()->all())->whereNotNull('stock')->orderBy('id')->lockForUpdate()->get() as $variant) {
            $before = $variant->stock;
            $quantity = $quantities[$variant->id];
            $variant->forceFill(['stock' => max(0, $before - $quantity)])->save();

            if ($quantity > $before) {
                $missing[] = $variant->full_name.' : '.($quantity - $before);
            }
            if ($before > 0 && $variant->stock === 0) {
                $this->notifications->toShopManagers(new InAppNotification(Phrase::of('Article épuisé'), $variant->full_name, 'bag', route('shop.edit', $variant->product, absolute: false)));
            }
        }

        return $missing;
    }
}
