<?php

namespace App\Enums;

/** États d'une commande (BOU-04). */
enum OrderStatus: string
{
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => __('À payer'),
            self::Paid => __('Payée'),
            self::Preparing => __('En préparation'),
            self::Ready => __('Prête'),
            self::Delivered => __('Livrée'),
            self::Cancelled => __('Annulée'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Unpaid => 'red',
            self::Paid, self::Preparing => 'yellow',
            self::Ready => 'blue',
            self::Delivered => 'green',
            self::Cancelled => 'gray',
        };
    }
}
