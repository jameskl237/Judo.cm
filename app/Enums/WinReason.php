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
            self::TwoWazaAri => __('deux waza-ari'),
            self::Score => __('avantage au score'),
            self::Penalties => __('pénalités'),
            self::Forfeit => __('forfait'),
        };
    }
}
