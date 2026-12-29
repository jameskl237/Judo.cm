<?php

namespace App\Enums;

enum PaymentOperator: string
{
    case Mtn = 'mtn';
    case Orange = 'orange';

    public function label(): string
    {
        return $this === self::Mtn ? __('MTN Mobile Money') : __('Orange Money');
    }
}
