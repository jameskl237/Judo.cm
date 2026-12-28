<?php

namespace App\Enums;

enum TransferStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'À valider',
            self::Approved => 'Validé',
            self::Refused => 'Refusé',
        };
    }
}
