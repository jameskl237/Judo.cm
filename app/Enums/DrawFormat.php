<?php

namespace App\Enums;

/** Formats de tirage (CMP-02). */
enum DrawFormat: string
{
    /** Un seul engagé. */
    case Walkover = 'walkover';
    case Pool = 'pool';
    case Groups = 'groups';
    case Elimination = 'elimination';

    public function label(): string
    {
        return match ($this) {
            self::Walkover => 'Vainqueur sans combat',
            self::Pool => 'Poule unique',
            self::Groups => 'Poules puis tableau',
            self::Elimination => 'Élimination directe avec repêchage',
        };
    }

    /** Ce que l'agent peut imposer, avec le nombre d'athlètes nécessaire. */
    public function minimum(): int
    {
        return match ($this) {
            self::Walkover => 1,
            self::Pool, self::Elimination => 2,
            self::Groups => 6,
        };
    }
}
