<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une taille et une couleur d'un produit, avec leur prix. Aucun champ en affectation de masse : ProductService écrit. */
class ProductVariant extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['price' => 'integer', 'available' => 'boolean', 'position' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** « 160 · Blanc », ou vide pour un produit sans choix. @return Attribute<string, never> */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => implode(' · ', array_filter([$this->size, $this->color], filled(...))));
    }
}
