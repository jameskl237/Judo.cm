<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('En attente'),
            self::Confirmed => __('Reçu'),
            self::Failed => __('Échec'),
        };
    }
}
