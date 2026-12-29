<?php

namespace App\Enums;

enum EntryStatus: string
{
    /** Frais d'engagement pas encore payés : la fédération ne le valide pas. */
    case Unpaid = 'unpaid';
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
            self::Unpaid => __('Paiement attendu'),
            self::Pending => __('À valider'),
            self::Validated => __('Validé'),
            self::Withdrawn => __('Retiré'),
            self::AwaitingPayment => __('Supplément à payer'),
            self::Disqualified => __('Disqualifié'),
        };
    }
}
