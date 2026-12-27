<?php

namespace App\Enums;

enum AccessLevel: int
{
    case None = 0;
    case View = 1;
    /** Contribue, uniquement sur son propre périmètre. */
    case Contribute = 2;
    case Manage = 3;

    public static function fromLetter(string $letter): self
    {
        return match ($letter) {
            'G' => self::Manage,
            'E' => self::Contribute,
            'C' => self::View,
            default => self::None,
        };
    }
}
