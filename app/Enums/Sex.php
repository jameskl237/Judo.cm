<?php

namespace App\Enums;

enum Sex: string
{
    case Male = 'M';
    case Female = 'F';

    public function label(): string
    {
        return $this === self::Male ? __('Hommes') : __('Femmes');
    }

    public function personLabel(): string
    {
        return $this === self::Male ? __('Homme') : __('Femme');
    }
}
