<?php

namespace App\Enums;

/** Ce que l'opérateur saisit au pupitre (CMP-10 à CMP-12). */
enum ContestActionType: string
{
    case Hajime = 'hajime';
    case Matte = 'matte';
    case SonoMama = 'sono_mama';
    case Yoshi = 'yoshi';
    case Osaekomi = 'osaekomi';
    case Toketa = 'toketa';
    case Ippon = 'ippon';
    case WazaAri = 'waza_ari';
    case Yuko = 'yuko';
    case Shido = 'shido';
    case HansokuMake = 'hansoku_make';
    /** Absent, blessé ou retiré : fusen-gachi ou kiken-gachi pour l'adversaire. */
    case Forfeit = 'forfeit';
    /** Annule la dernière action, qui reste dans l'historique. */
    case Undo = 'undo';

    /** L'action vise un combattant : celui qui marque, immobilise, est pénalisé ou déclare forfait. */
    public function hasSide(): bool
    {
        return in_array($this, [self::Osaekomi, self::Ippon, self::WazaAri, self::Yuko, self::Shido, self::HansokuMake, self::Forfeit], true);
    }

    public function isClock(): bool
    {
        return in_array($this, [self::Hajime, self::Matte, self::SonoMama, self::Yoshi], true);
    }

    public function isScore(): bool
    {
        return in_array($this, [self::Ippon, self::WazaAri, self::Yuko], true);
    }

    public function isFault(): bool
    {
        return in_array($this, [self::Shido, self::HansokuMake, self::Forfeit], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Hajime => __('Hajime'),
            self::Matte => __('Matte'),
            self::SonoMama => __('Sono-mama'),
            self::Yoshi => __('Yoshi'),
            self::Osaekomi => __('Osaekomi'),
            self::Toketa => __('Toketa'),
            self::Ippon => __('Ippon'),
            self::WazaAri => __('Waza-ari'),
            self::Yuko => __('Yuko'),
            self::Shido => __('Shido'),
            self::HansokuMake => __('Hansoku-make'),
            self::Forfeit => __('Forfait'),
            self::Undo => __('Annulation'),
        };
    }
}
