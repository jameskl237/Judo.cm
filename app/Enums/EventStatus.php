<?php

namespace App\Enums;

/** « Terminé » n'est jamais enregistré : il se déduit des dates. */
enum EventStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Brouillon'),
            self::Published => __('Publié'),
            self::Cancelled => __('Annulé'),
        };
    }
}
