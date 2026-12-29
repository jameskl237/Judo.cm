<?php

namespace App\Enums;

enum DrawStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    /** Retiré après publication, avec un motif (CMP-04, NF-09). */
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Brouillon'),
            self::Published => __('Publié'),
            self::Withdrawn => __('Retiré'),
        };
    }
}
