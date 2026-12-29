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
            self::Athlete => __('Athlète'),
            self::Coach => __('Coach'),
            self::Referee => __('Arbitre'),
        };
    }
}
