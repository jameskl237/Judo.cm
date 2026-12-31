<?php

namespace App\Enums;

/** Matériel vendu par la fédération (cahier des charges, module 7). */
enum ProductKind: string
{
    case Judogi = 'judogi';
    case Belt = 'belt';
    case Bib = 'bib';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Judogi => __('Judogi'),
            self::Belt => __('Ceinture'),
            self::Bib => __('Dossard'),
            self::Other => __('Autre matériel'),
        };
    }
}
