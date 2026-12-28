<?php

namespace App\Listeners;

use App\Events\PaymentConfirmed;
use App\Models\Licence;
use App\Services\Federation\LicenceService;

/** Synchrone : la licence et son paiement changent d'état dans la même transaction. */
class MarkLicenceAsPaid
{
    public function __construct(private LicenceService $licences) {}

    public function handle(PaymentConfirmed $event): void
    {
        if ($event->payment->payable instanceof Licence) {
            $this->licences->markAsPaid($event->payment->payable);
        }
    }
}
