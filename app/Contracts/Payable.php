<?php

namespace App\Contracts;

/** Ce qui se paie : licence, puis engagement et commande. Le module Payments ne connaît que ce contrat. */
interface Payable
{
    public function awaitsPayment(): bool;

    public function paymentAmount(): int;

    public function paymentLabel(): string;

    /** Le club qui paie, ou null pour un particulier. */
    public function payerClubId(): ?string;

    /** L'écran où l'on suit ce qui est payé. */
    public function paymentUrl(): string;
}
