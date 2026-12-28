<?php

namespace App\Enums;

enum Sex: string
{
    case Male = 'M';
    case Female = 'F';

    public function label(): string
    {
        return $this === self::Male ? 'Hommes' : 'Femmes';
    }

    public function personLabel(): string
    {
        return $this === self::Male ? 'Homme' : 'Femme';
    }
}
