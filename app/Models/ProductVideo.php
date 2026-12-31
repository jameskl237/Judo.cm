<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Vidéo d'un produit. Écrite par ProductVideoService. */
class ProductVideo extends Model
{
    use HasUlids;

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function path(): string
    {
        return Storage::disk('local')->path($this->file);
    }
}
