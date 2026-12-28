<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Remplace l'agrégateur tant que la fédération ne l'a pas choisi. Aucun argent ne circule.
 * Son retour est signé comme celui d'un vrai prestataire et suit le même chemin.
 */
class SimulatedGateway implements PaymentGateway
{
    public const SIGNATURE_HEADER = 'X-Signature';

    public function name(): string
    {
        return 'simulated';
    }

    public function start(Payment $payment, #[SensitiveParameter] string $phone): string
    {
        return 'SIM-'.Str::upper(Str::random(10));
    }

    public function verify(Request $request): ?PaymentNotification
    {
        $body = $request->getContent();

        if (! hash_equals($this->sign($body), (string) $request->header(self::SIGNATURE_HEADER))) {
            return null;
        }

        $data = json_decode($body, true);

        return new PaymentNotification($data['payment'], $data['reference'], $data['amount'], $data['succeeded']);
    }

    /** Le retour que l'agrégateur enverrait pour ce paiement. */
    public function callback(Payment $payment, bool $succeeded, ?int $amount = null): Request
    {
        $body = json_encode([
            'payment' => $payment->id, 'reference' => (string) $payment->provider_reference,
            'amount' => $amount ?? $payment->amount, 'succeeded' => $succeeded,
        ], JSON_THROW_ON_ERROR);
        $request = Request::create('/api/v1/payments/webhook', 'POST', content: $body);
        $request->headers->set(self::SIGNATURE_HEADER, $this->sign($body));

        return $request;
    }

    private function sign(string $body): string
    {
        return hash_hmac('sha256', $body, 'paiement-simule|'.config('app.key'));
    }
}
