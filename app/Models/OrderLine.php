<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Un article d'une commande, avec son nom et son prix du jour de la commande. */
class OrderLine extends Model
{
    use HasUlids;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['price' => 'integer', 'quantity' => 'integer'];
    }

    /** @return Attribute<int, never> */
    protected function total(): Attribute
    {
        return Attribute::get(fn (): int => $this->price * $this->quantity);
    }
}
