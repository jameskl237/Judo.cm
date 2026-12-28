<?php

namespace App\Contracts;

/** Ce qui se paie : licence, puis engagement et commande. Le module Payments ne connaît que ce contrat. */
interface Payable
{
    public function awaitsPayment(): bool;

    public function paymentAmount(): int;

    public function paymentLabel(): string;

    public function payerName(): string;
}
