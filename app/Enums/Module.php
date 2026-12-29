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
            self::Admin => __('Administration'),
            self::Athletes => __('Athlètes'),
            self::Events => __('Événements'),
            self::Competition => __('Compétition'),
            self::Video => __('Vidéo'),
            self::Academy => __('Académie'),
            self::Shop => __('Boutique'),
        };
    }
}
