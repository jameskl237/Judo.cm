<?php

namespace App\Enums;

enum AccountStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Disabled = 'disabled';

    public function label(): string
    {
        return match ($this) {
            self::Invited => __('Invitation envoyée'),
            self::Active => __('Actif'),
            self::Disabled => __('Désactivé'),
        };
    }
}
