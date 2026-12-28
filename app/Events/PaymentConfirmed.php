<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class PaymentConfirmed
{
    use Dispatchable;

    public function __construct(public Payment $payment) {}
}
