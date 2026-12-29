<?php

namespace App\Services\Events;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use App\Models\WeighIn;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use App\Services\Payments\PaymentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/** Surclassement et sous-classement : le président accepte et fixe les frais, le club paie. */
class CategoryChangeService
{
    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private NotificationService $notifications,
        private PaymentService $payments,
    ) {}

    /**
     * Les décisions de pesée déjà prises gardent leur montant.
     *
     * @param  array<string, mixed>  $input  accepted, et fee en FCFA si accepté
     */
    public function configure(User $actor, Event $event, array $input): Event
    {
        $this->authorize($this->access->canDecideCategoryChanges($actor), 'Seul le président accepte le surclassement et fixe ses frais.');
        $data = Validator::make($input, [
            'accepted' => ['required', 'boolean'],
            'fee' => ['nullable', 'required_if_accepted:accepted', 'integer', 'between:100,1000000'],
        ], ['fee.required_if_accepted' => __('Indiquez le montant des frais.')])->validate();

        return DB::transaction(function () use ($actor, $event, $data) {
            $event = Event::lockForUpdate()->findOrFail($event->id);

            if ($event->type !== EventType::Competition || $event->status === EventStatus::Cancelled || $event->isOver()) {
                throw ValidationException::withMessages(['accepted' => __('Ce réglage concerne une compétition qui n\'est ni annulée ni terminée.')]);
            }

            $fee = filter_var($data['accepted'], FILTER_VALIDATE_BOOLEAN) ? (int) $data['fee'] : null;

            if ($fee !== $event->category_change_fee) {
                $event->forceFill(['category_change_fee' => $fee])->save();
                $this->audit->record('evenement.surclassement', $actor, $event, ['montant' => $fee]);
            }

            return $event;
        });
    }

    /** @param array<string, mixed> $input operator et phone */
    public function pay(User $actor, WeighIn $weighIn, #[SensitiveParameter] array $input, ?string $idempotencyKey = null): Payment
    {
        $this->authorize($this->access->canManageEntries($actor, $weighIn->entry->club_id), "Vous n'avez pas le droit de payer pour ce club.");

        return $this->payments->start($actor, $weighIn, $input, $idempotencyKey);
    }

    /** Appelé par la confirmation d'un paiement, jamais par une personne. */
    public function markAsPaid(WeighIn $weighIn): void
    {
        DB::transaction(function () use ($weighIn) {
            $event = Event::lockForUpdate()->findOrFail($weighIn->entry->event_id);
            $entry = Entry::with(['athlete', 'weighIn.category'])->lockForUpdate()->findOrFail($weighIn->entry_id);
            WeighIn::whereKey($weighIn->id)->whereNull('paid_at')->update(['paid_at' => now()]);
            $current = $entry->weighIn;

            // Payé deux fois, rendu inutile par une nouvelle pesée, ou arrivé après le tirage de la nouvelle catégorie.
            if ($event->status !== EventStatus::Published || $entry->status !== EntryStatus::AwaitingPayment || $current?->category === null
                || Draw::published()->where('event_category_id', $current->event_category_id)->exists()) {
                $this->audit->record('pesee.paiement_a_rembourser', null, $entry);
                $this->notifications->toFederation($this->alert($event, Phrase::of('Frais à rembourser'), "{$entry->person_name} · {$event->title}"));

                return;
            }

            $entry->category()->associate($current->category);
            $entry->forceFill(['status' => EntryStatus::Validated])->save();
            $this->audit->record('pesee.frais_payes', null, $entry, ['apres' => Phrase::french(fn (): string => $current->category->label)]);
            $this->notifications->toClub($entry->club_id, $this->alert($event, Phrase::of(':decision confirmé', ['decision' => Phrase::label($current->decision)]), Phrase::of(':person · :category · :event', ['person' => $entry->person_name, 'category' => $current->category->phrase(), 'event' => $event->title])));
        });
    }

    private function alert(Event $event, string|Phrase $title, string|Phrase $body): InAppNotification
    {
        return new InAppNotification($title, $body, 'calendar', route('events.show', $event, absolute: false));
    }

    private function authorize(bool $allowed, string $message): void
    {
        throw_unless($allowed, AuthorizationException::class, $message);
    }
}
