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
            self::Athlete => __('Athlète'),
            self::Coach => __('Coach'),
            self::Referee => __('Arbitre'),
            self::Official => __('Officiel'),
        };
    }

    public function plural(): string
    {
        return match ($this) {
            self::Athlete => __('Athlètes'),
            self::Coach => __('Coachs'),
            self::Referee => __('Arbitres'),
            self::Official => __('Officiels'),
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
