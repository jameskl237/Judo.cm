<?php

namespace App\Enums;

enum ContentTheme: string
{
    case Kata = 'kata';
    case Standing = 'standing';
    case Ground = 'ground';
    case Methodology = 'methodology';

    public function label(): string
    {
        return match ($this) {
            self::Kata => __('Katas'),
            self::Standing => __('Techniques debout'),
            self::Ground => __('Techniques au sol'),
            self::Methodology => __('Méthodologie'),
        };
    }
}
