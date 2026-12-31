<?php

namespace App\Listeners;

use App\Events\PaymentConfirmed;
use App\Models\Order;
use App\Services\Shop\OrderService;

/** Synchrone : la commande et le paiement changent dans la même transaction. */
class ConfirmOrder
{
    public function __construct(private OrderService $orders) {}

    public function handle(PaymentConfirmed $event): void
    {
        if ($event->payment->payable instanceof Order) {
            $this->orders->markAsPaid($event->payment->payable);
        }
    }
}
