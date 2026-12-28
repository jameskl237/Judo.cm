<?php

namespace App\Enums;

/** Colonnes de la matrice des droits du cahier des charges. */
enum Module: string
{
    case Admin = 'admin';
    case Athletes = 'athletes';
    case Events = 'events';
    case Competition = 'competition';
    case Video = 'video';
    case Academy = 'academy';
    case Shop = 'shop';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administration',
            self::Athletes => 'Athlètes',
            self::Events => 'Événements',
            self::Competition => 'Compétition',
            self::Video => 'Vidéo',
            self::Academy => 'Académie',
            self::Shop => 'Boutique',
        };
    }
}
