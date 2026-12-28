<?php

namespace App\Enums;

enum BadgeKind: string
{
    case Athlete = 'athlete';
    case Coach = 'coach';
    case Referee = 'referee';
    case Official = 'official';

    public function label(): string
    {
        return match ($this) {
            self::Athlete => 'Athlète',
            self::Coach => 'Coach',
            self::Referee => 'Arbitre',
            self::Official => 'Officiel',
        };
    }

    /** La couleur du bandeau se reconnaît de loin. */
    public function color(): string
    {
        return match ($this) {
            self::Athlete => 'bg-brand text-white',
            self::Coach => 'bg-flag-yellow text-ink',
            self::Referee => 'bg-flag-red text-white',
            self::Official => 'bg-ink text-white',
        };
    }
}
