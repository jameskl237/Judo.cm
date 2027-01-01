<?php

namespace App\Enums;

/** Ce que l'opérateur saisit au pupitre (CMP-10 à CMP-12). */
enum ContestActionType: string
{
    case Hajime = 'hajime';
    case Matte = 'matte';
    case SonoMama = 'sono_mama';
    case Yoshi = 'yoshi';
    /** Le combat passe au golden score sans attendre la fin du temps. */
    case GoldenScore = 'golden_score';
    case Osaekomi = 'osaekomi';
    case Toketa = 'toketa';
    case Ippon = 'ippon';
    case WazaAri = 'waza_ari';
    case Yuko = 'yuko';
    case Shido = 'shido';
    case HansokuMake = 'hansoku_make';
    /** Absent, blessé ou retiré : fusen-gachi ou kiken-gachi pour l'adversaire. */
    case Forfeit = 'forfeit';
    /** Hantei : à égalité au bout du temps, les arbitres désignent le vainqueur (CMP-16). */
    case Decision = 'decision';
    /** Annule la dernière action, qui reste dans l'historique. */
    case Undo = 'undo';
    /** Remplace ou retire une décision passée, à son instant (CMP-14). */
    case Correction = 'correction';
    /** Rouvre un résultat validé, avec un motif (CMP-14). */
    case Reopen = 'reopen';

    /** L'action vise un combattant : celui qui marque, immobilise, est pénalisé ou déclare forfait. */
    public function hasSide(): bool
    {
        return in_array($this, [self::Osaekomi, self::Ippon, self::WazaAri, self::Yuko, self::Shido, self::HansokuMake, self::Forfeit, self::Decision], true);
    }

    public function isClock(): bool
    {
        return in_array($this, [self::Hajime, self::Matte, self::SonoMama, self::Yoshi, self::GoldenScore], true);
    }

    public function isScore(): bool
    {
        return in_array($this, [self::Ippon, self::WazaAri, self::Yuko], true);
    }

    public function isFault(): bool
    {
        return in_array($this, [self::Shido, self::HansokuMake, self::Forfeit], true);
    }

    /** Les décisions qui peuvent remplacer celle-ci. @return list<self> */
    public function alternatives(): array
    {
        return match (true) {
            $this->isScore() => [self::Ippon, self::WazaAri, self::Yuko],
            $this->isFault() => [self::Shido, self::HansokuMake, self::Forfeit],
            $this === self::Osaekomi, $this === self::Decision => [$this],
            default => [],
        };
    }

    /** Ne s'enregistre pas comme une action de combat ordinaire. */
    public function isCorrection(): bool
    {
        return in_array($this, [self::Correction, self::Reopen], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Hajime => __('Hajime'),
            self::Matte => __('Matte'),
            self::SonoMama => __('Sono-mama'),
            self::Yoshi => __('Yoshi'),
            self::GoldenScore => __('Golden score'),
            self::Osaekomi => __('Osaekomi'),
            self::Toketa => __('Toketa'),
            self::Ippon => __('Ippon'),
            self::WazaAri => __('Waza-ari'),
            self::Yuko => __('Yuko'),
            self::Shido => __('Shido'),
            self::HansokuMake => __('Hansoku-make'),
            self::Forfeit => __('Forfait'),
            self::Decision => __('Hantei'),
            self::Undo => __('Annulation'),
            self::Correction => __('Correction'),
            self::Reopen => __('Résultat rouvert'),
        };
    }
}
