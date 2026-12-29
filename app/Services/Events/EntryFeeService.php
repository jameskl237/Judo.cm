<?php

namespace App\Services\Events;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Models\Entry;
use App\Models\EntryFee;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use App\Services\Payments\PaymentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/** Frais d'engagement (EVT-07) : le club paie en une fois tout ce qu'il doit pour un événement. */
class EntryFeeService
{
    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private NotificationService $notifications,
        private PaymentService $payments,
    ) {}

    /** @param array<string, mixed> $input operator et phone */
    public function pay(User $actor, Event $event, string $clubId, #[SensitiveParameter] array $input, ?string $idempotencyKey = null): Payment
    {
        throw_unless($this->access->canManageEntries($actor, $clubId), AuthorizationException::class, __('Vous n\'avez pas le droit de payer pour ce club.'));

        // Le même envoi répété rend le même paiement, même s'il a déjà été confirmé.
        $same = $idempotencyKey === null ? null : Payment::firstWhere(['payer_id' => $actor->id, 'idempotency_key' => $idempotencyKey]);

        if ($same?->payable instanceof EntryFee && $same->payable->event_id === $event->id && $same->payable->club_id === $clubId) {
            return $same;
        }

        return $this->payments->start($actor, $this->prepare($event, $clubId), $input, $idempotencyKey);
    }

    /** Appelé par la confirmation d'un paiement, jamais par une personne. */
    public function markAsPaid(EntryFee $fee): void
    {
        DB::transaction(function () use ($fee) {
            $event = Event::lockForUpdate()->findOrFail($fee->event_id);
            $fee = EntryFee::with(['entries.athlete', 'entries.user'])->findOrFail($fee->id);
            [$expected, $useless] = $fee->entries->partition(
                fn (Entry $entry): bool => $fee->paid_at === null && $event->status === EventStatus::Published && $entry->status === EntryStatus::Unpaid
            );

            foreach ($expected as $entry) {
                $entry->forceFill(['status' => EntryStatus::Pending, 'paid_at' => now()])->save();
                $this->audit->record('engagement.paye', null, $entry, ['montant' => $entry->fee_amount]);
            }

            if ($expected->isNotEmpty()) {
                $this->notifications->toFederation($this->alert($event, $expected->count() > 1 ? Phrase::of(':count engagements à valider', ['count' => $expected->count()]) : Phrase::of('Engagement à valider'), $event->title));
            }

            // Payé deux fois, retiré pendant le paiement, ou événement annulé.
            foreach ($useless as $entry) {
                $this->audit->record('engagement.paiement_a_rembourser', null, $entry, ['montant' => $entry->fee_amount]);
                $this->notifications->toFederation($this->alert($event, Phrase::of('Frais à rembourser'), "{$entry->person_name} · {$event->title}"));
            }

            $fee->forceFill(['paid_at' => $fee->paid_at ?? now()])->save();
        });
    }

    /** Paiements de ces clubs pour un événement, le plus récent d'abord. @return Builder<EntryFee> */
    public function visibleTo(User $actor, Event $event): Builder
    {
        $clubIds = $this->access->eventClubIds($actor);

        return EntryFee::where('event_id', $event->id)->when($clubIds !== null, fn ($query) => $query->whereIn('club_id', $clubIds))->latest('id');
    }

    /** Reprend le groupe déjà préparé s'il couvre exactement les mêmes engagements. */
    private function prepare(Event $event, string $clubId): EntryFee
    {
        return DB::transaction(function () use ($event, $clubId) {
            $event = Event::lockForUpdate()->findOrFail($event->id);

            if (! $event->acceptsEntries()) {
                throw ValidationException::withMessages(['payment' => __('Les engagements de cet événement sont fermés : ils ne se paient plus.')]);
            }

            $entries = $event->entries()->where(['club_id' => $clubId, 'status' => EntryStatus::Unpaid])->orderBy('id')->get();

            if ($entries->isEmpty()) {
                throw ValidationException::withMessages(['payment' => __('Aucun paiement n\'est attendu.')]);
            }

            $open = EntryFee::with(['entries', 'payment'])->where(['event_id' => $event->id, 'club_id' => $clubId])->whereNull('paid_at')->get();

            if ($open->contains(fn (EntryFee $fee): bool => $fee->payment?->isWaiting() ?? false)) {
                throw ValidationException::withMessages(['payment' => __('Un paiement est déjà en cours. Répondez à la demande reçue sur le téléphone.')]);
            }

            $amount = (int) $entries->sum('fee_amount');
            $same = $open->first(fn (EntryFee $fee): bool => $fee->amount === $amount && $fee->entries->modelKeys() == $entries->modelKeys());

            if ($same) {
                return $same;
            }

            $fee = (new EntryFee)->forceFill(['event_id' => $event->id, 'club_id' => $clubId, 'amount' => $amount]);
            $fee->save();
            $fee->entries()->attach($entries->modelKeys());

            return $fee;
        });
    }

    private function alert(Event $event, string|Phrase $title, string|Phrase $body): InAppNotification
    {
        return new InAppNotification($title, $body, 'calendar', route('events.show', $event, absolute: false));
    }
}
