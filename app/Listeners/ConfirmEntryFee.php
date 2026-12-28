<?php

namespace App\Listeners;

use App\Events\PaymentConfirmed;
use App\Models\EntryFee;
use App\Services\Events\EntryFeeService;

/** Synchrone : les engagements et le paiement changent dans la même transaction. */
class ConfirmEntryFee
{
    public function __construct(private EntryFeeService $fees) {}

    public function handle(PaymentConfirmed $event): void
    {
        if ($event->payment->payable instanceof EntryFee) {
            $this->fees->markAsPaid($event->payment->payable);
        }
    }
}
