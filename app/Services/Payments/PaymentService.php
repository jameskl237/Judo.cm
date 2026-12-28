<?php

namespace App\Services\Payments;

use App\Contracts\Payable;
use App\Contracts\PaymentGateway;
use App\Enums\PaymentOperator;
use App\Enums\PaymentStatus;
use App\Events\PaymentConfirmed;
use App\Models\Payment;
use App\Models\User;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;

/** Paiements Mobile Money et Orange Money, communs aux licences, engagements et commandes. */
class PaymentService
{
    /** Au-delà, un paiement resté sans réponse n'empêche plus un nouvel essai. */
    private const PENDING_MINUTES = 15;

    public function __construct(private AuditLogger $audit) {}

    /**
     * L'appelant a déjà vérifié le droit de payer cet objet.
     *
     * @param  array<string, mixed>  $input  operator et phone ; le numéro n'est transmis qu'à l'agrégateur
     */
    public function start(User $payer, Payable&Model $payable, #[SensitiveParameter] array $input, ?string $idempotencyKey = null): Payment
    {
        $phone = is_string($input['phone'] ?? null) ? $input['phone'] : null;
        $data = Validator::make([
            'operator' => $input['operator'] ?? null,
            'phone' => $phone ? (PhoneNumber::normalize($phone) ?? 'invalide') : null,
            'idempotency_key' => $idempotencyKey,
        ], [
            'operator' => ['required', Rule::enum(PaymentOperator::class)],
            'phone' => ['required', 'starts_with:+'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ])->validate();

        [$payment, $isNew] = DB::transaction(function () use ($payer, $payable, $data, $idempotencyKey) {
            /** @var Payable&Model $locked */
            $locked = $payable->newQuery()->lockForUpdate()->findOrFail($payable->getKey());

            if ($idempotencyKey !== null && $same = Payment::firstWhere(['payer_id' => $payer->id, 'idempotency_key' => $idempotencyKey])) {
                if (! $same->payable()->is($locked)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Cette clé a déjà servi pour un autre paiement.']);
                }

                return [$same, false];
            }

            if (! $locked->awaitsPayment()) {
                throw ValidationException::withMessages(['payment' => "Aucun paiement n'est attendu."]);
            }

            $pending = Payment::whereMorphedTo('payable', $locked)->where('status', PaymentStatus::Pending)
                ->where('created_at', '>', now()->subMinutes(self::PENDING_MINUTES))->exists();

            if ($pending) {
                throw ValidationException::withMessages(['payment' => 'Un paiement est déjà en cours. Répondez à la demande reçue sur le téléphone.']);
            }

            $payment = new Payment(['amount' => $locked->paymentAmount(), 'operator' => $data['operator']]);
            $payment->payable()->associate($locked);
            $payment->forceFill([
                'payer_id' => $payer->id, 'payer_club_id' => $locked->payerClubId(), 'idempotency_key' => $idempotencyKey,
                'provider' => $this->gateway()->name(), 'status' => PaymentStatus::Pending,
            ])->save();
            $this->audit->record('paiement.demande', $payer, $payment, ['montant' => $payment->amount]);

            return [$payment, true];
        });

        if (! $isNew) {
            return $payment;
        }

        // Hors transaction : l'appel réseau peut durer.
        try {
            $payment->forceFill(['provider_reference' => $this->gateway()->start($payment, $data['phone'])])->save();
        } catch (Throwable $e) {
            report($e);
            $payment->forceFill(['status' => PaymentStatus::Failed])->save();

            throw ValidationException::withMessages(['payment' => "L'opérateur ne répond pas. Réessayez dans quelques minutes."]);
        }

        return $payment;
    }

    /** Seul ce retour signé confirme un paiement. L'agrégateur peut l'envoyer plusieurs fois. */
    public function handleCallback(Request $request): void
    {
        $notification = $this->gateway()->verify($request)
            ?? throw new AuthorizationException('Signature invalide.');

        // Un seul numéro de reçu à la fois.
        Cache::lock('payment-receipts', 10)->block(5, fn () => DB::transaction(function () use ($notification) {
            $payment = Payment::where('provider', $this->gateway()->name())->lockForUpdate()->findOrFail($notification->paymentId);

            if ($payment->status === PaymentStatus::Confirmed) {
                return;
            }

            if (! $notification->succeeded) {
                if ($payment->status === PaymentStatus::Pending) {
                    $payment->forceFill(['status' => PaymentStatus::Failed])->save();
                    $this->audit->record('paiement.echec', null, $payment);
                }

                return;
            }

            if ($notification->amount !== $payment->amount) {
                $this->audit->record('paiement.montant_different', null, $payment, ['attendu' => $payment->amount, 'recu' => $notification->amount]);

                return;
            }

            $payment->forceFill([
                'status' => PaymentStatus::Confirmed, 'confirmed_at' => now(),
                'provider_reference' => $notification->providerReference, 'receipt_number' => $this->nextReceiptNumber(),
            ])->save();
            $this->audit->record('paiement.confirmation', null, $payment, ['montant' => $payment->amount, 'recu' => $payment->receipt_number]);
            PaymentConfirmed::dispatch($payment);
        }));
    }

    /** Résolu à l'usage : sans agrégateur, seul le paiement est indisponible. */
    private function gateway(): PaymentGateway
    {
        return app(PaymentGateway::class);
    }

    private function nextReceiptNumber(): string
    {
        $prefix = today()->year.'-';
        $last = Payment::where('receipt_number', 'like', $prefix.'%')->lockForUpdate()->max('receipt_number');

        return $prefix.sprintf('%06d', $last ? (int) substr($last, strlen($prefix)) + 1 : 1);
    }
}
