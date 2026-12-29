<?php

namespace App\Enums;

/** Langues de l'interface (NF-11). Le texte français sert de clé dans lang/en.json et lang/ja.json. */
enum Language: string
{
    case French = 'fr';
    case English = 'en';
    case Japanese = 'ja';

    /** Cookie du choix, gardé un an, même sans compte. */
    public const COOKIE = 'judocm_langue';

    /** Chaque langue s'écrit dans sa propre langue. */
    public function label(): string
    {
        return match ($this) {
            self::French => 'Français',
            self::English => 'English',
            self::Japanese => '日本語',
        };
    }

    public function short(): string
    {
        return $this === self::Japanese ? '日本' : strtoupper($this->value);
    }

    public static function current(): self
    {
        return self::tryFrom(app()->getLocale()) ?? self::French;
    }
}
