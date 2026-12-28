<?php

namespace App\Enums;

enum WeighInDecision: string
{
    case Compliant = 'compliant';
    /** Trop lourd : passe dans la catégorie au-dessus, contre des frais. */
    case MovedUp = 'moved_up';
    /** Trop léger : passe dans la catégorie en dessous, contre des frais. */
    case MovedDown = 'moved_down';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Compliant => 'Conforme',
            self::MovedUp => 'Surclassement',
            self::MovedDown => 'Sous-classement',
            self::Refused => 'Refusé : hors catégorie',
        };
    }
}
