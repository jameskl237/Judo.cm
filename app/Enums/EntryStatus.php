<?php

namespace App\Enums;

enum EntryStatus: string
{
    case Pending = 'pending';
    case Validated = 'validated';
    /** Désengagé par le club, ou refusé par la fédération avec un motif. */
    case Withdrawn = 'withdrawn';
    /** Surclassé ou sous-classé à la pesée : le club doit payer les frais. */
    case AwaitingPayment = 'awaiting_payment';
    /** Après la pesée (EVT-10). */
    case Disqualified = 'disqualified';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'À valider',
            self::Validated => 'Validé',
            self::Withdrawn => 'Retiré',
            self::AwaitingPayment => 'Frais à payer',
            self::Disqualified => 'Disqualifié',
        };
    }
}
