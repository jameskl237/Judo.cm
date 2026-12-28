<?php

namespace App\Listeners;

use App\Events\PaymentConfirmed;
use App\Models\WeighIn;
use App\Services\Events\CategoryChangeService;

/** Synchrone : la catégorie et le paiement changent dans la même transaction. */
class ConfirmCategoryChange
{
    public function __construct(private CategoryChangeService $changes) {}

    public function handle(PaymentConfirmed $event): void
    {
        if ($event->payment->payable instanceof WeighIn) {
            $this->changes->markAsPaid($event->payment->payable);
        }
    }
}
