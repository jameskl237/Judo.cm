<?php

namespace App\Enums;

enum LicenceFunction: string
{
    case Athlete = 'athlete';
    case Coach = 'coach';
    case Referee = 'referee';

    public function label(): string
    {
        return match ($this) {
            self::Athlete => 'Athlète',
            self::Coach => 'Coach',
            self::Referee => 'Arbitre',
        };
    }
}
