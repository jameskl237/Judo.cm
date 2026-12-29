<?php

namespace App\Enums;

enum ScopeType: string
{
    case Federation = 'federation';
    case Club = 'club';
    case Event = 'event';
    case Own = 'own';

    public function label(): string
    {
        return match ($this) {
            self::Federation => __('Fédération'),
            self::Club => __('Club'),
            self::Event => __('Événements désignés'),
            self::Own => __('Son profil'),
        };
    }
}
