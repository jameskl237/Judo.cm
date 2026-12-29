<?php

namespace App\Enums;

/** Le club d'arrivée accepte, puis la fédération valide. Un refus à l'une des deux étapes annule tout. */
enum TransferStatus: string
{
    case AwaitingClub = 'awaiting_club';
    case Pending = 'pending';
    case Approved = 'approved';
    case Refused = 'refused';

    /** Étapes où une décision est encore attendue. */
    public const OPEN = [self::AwaitingClub, self::Pending];

    public function isOpen(): bool
    {
        return in_array($this, self::OPEN, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::AwaitingClub => __('Attente du club'),
            self::Pending => __('Attente fédération'),
            self::Approved => __('Validé'),
            self::Refused => __('Refusé'),
        };
    }
}
