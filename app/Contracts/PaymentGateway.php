<?php

namespace App\Contracts;

use App\Models\Payment;
use App\Services\Payments\PaymentNotification;
use Illuminate\Http\Request;
use SensitiveParameter;

/** L'agrégateur Mobile Money : une classe par prestataire. */
interface PaymentGateway
{
    public function name(): string;

    /** Demande le paiement sur ce téléphone et renvoie la référence de l'agrégateur. */
    public function start(Payment $payment, #[SensitiveParameter] string $phone): string;

    /** Renvoie null si la signature est absente ou fausse. */
    public function verify(Request $request): ?PaymentNotification;
}
