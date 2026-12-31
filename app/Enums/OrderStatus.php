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

    /** L'état suivant pour la fédération, une fois la commande payée. */
    public function next(): ?self
    {
        return match ($this) {
            self::Paid => self::Preparing,
            self::Preparing => self::Ready,
            self::Ready => self::Delivered,
            default => null,
        };
    }

    /** Pour corriger une erreur. */
    public function previous(): ?self
    {
        return match ($this) {
            self::Preparing => self::Paid,
            self::Ready => self::Preparing,
            self::Delivered => self::Ready,
            default => null,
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
