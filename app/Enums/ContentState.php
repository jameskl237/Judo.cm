<?php

namespace App\Enums;

enum ContentState: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Published = 'published';
    /** Renvoyé à son auteur par le staff technique, avec un motif. */
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Brouillon'),
            self::Submitted => __('À valider'),
            self::Published => __('Publié'),
            self::Returned => __('À corriger'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Submitted => 'yellow',
            self::Published => 'green',
            self::Returned => 'red',
        };
    }
}
