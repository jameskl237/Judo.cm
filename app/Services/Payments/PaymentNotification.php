<?php

namespace App\Services\Payments;

final readonly class PaymentNotification
{
    public function __construct(
        public string $paymentId,
        public string $providerReference,
        public int $amount,
        public bool $succeeded,
    ) {}
}
