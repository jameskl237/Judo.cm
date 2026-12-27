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
            self::Federation => 'Fédération',
            self::Club => 'Club',
            self::Event => 'Événements désignés',
            self::Own => 'Son profil',
        };
    }
}
