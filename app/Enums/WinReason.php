<?php

namespace App\Enums;

/** Motif de victoire (conception, chapitre 06). */
enum WinReason: string
{
    case Ippon = 'ippon';
    case TwoWazaAri = 'two_waza_ari';
    case Score = 'score';
    case Penalties = 'penalties';
    case Forfeit = 'forfeit';

    public function label(): string
    {
        return match ($this) {
            self::Ippon => 'ippon',
            self::TwoWazaAri => 'deux waza-ari',
            self::Score => 'avantage au score',
            self::Penalties => 'pénalités',
            self::Forfeit => 'forfait',
        };
    }
}
