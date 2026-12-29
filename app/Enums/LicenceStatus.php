<?php

namespace App\Enums;

enum LicenceStatus: string
{
    case Requested = 'requested';
    case Paid = 'paid';
    case Validated = 'validated';
    case Refused = 'refused';
    /** Jamais enregistré : déduit de la fin de la saison. */
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Requested => __('Paiement attendu'),
            self::Paid => __('À valider'),
            self::Validated => __('Validée'),
            self::Refused => __('Refusée'),
            self::Expired => __('Expirée'),
        };
    }
}
