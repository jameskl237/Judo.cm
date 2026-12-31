<?php

namespace App\Models;

use App\Enums\ProductKind;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** Produit de la boutique. Aucun champ en affectation de masse : ProductService écrit. */
class Product extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => ProductKind::class, 'photos' => 'array', 'visible' => 'boolean'];
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position');
    }

    /** @return HasMany<ProductVideo, $this> */
    public function videos(): HasMany
    {
        return $this->hasMany(ProductVideo::class)->orderBy('id');
    }

    /** Liens temporaires, clé : chemin. @return Attribute<array<string, string>, never> */
    protected function photoUrls(): Attribute
    {
        return Attribute::get(fn (): array => collect($this->photos)
            ->mapWithKeys(fn (string $path): array => [$path => Storage::disk('local')->temporaryUrl($path, now()->addMinutes(30))])->all());
    }

    /** « 15 000 FCFA », « à partir de 15 000 FCFA » ou « Épuisé ». @return Attribute<string, never> */
    protected function priceLabel(): Attribute
    {
        return Attribute::get(function (): string {
            $prices = $this->variants->where('available', true)->pluck('price')->unique();
            $price = number_format((int) $prices->min(), 0, ',', ' ').' FCFA';

            return match ($prices->count()) {
                0 => __('Épuisé'),
                1 => $price,
                default => __('à partir de :price', ['price' => $price]),
            };
        });
    }
}
