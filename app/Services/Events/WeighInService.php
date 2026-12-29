<?php

namespace App\Services\Events;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\LicenceFunction;
use App\Enums\WeighInDecision;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\User;
use App\Models\WeighIn;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Competition\DrawService;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Pesée officielle (EVT-10) : conforme, surclassé ou sous-classé contre des frais, ou refusé. */
class WeighInService
{
    private const WEIGHABLE = [EntryStatus::Validated, EntryStatus::AwaitingPayment, EntryStatus::Disqualified];

    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private NotificationService $notifications,
    ) {}

    /**
     * Sans décision, seul un poids conforme est enregistré. Une nouvelle pesée corrige la précédente.
     *
     * @param  array<string, mixed>  $input  weight, puis hors catégorie : change ou refuse
     */
    public function record(User $actor, Entry $entry, array $input): WeighIn
    {
        $this->authorize($actor, $entry->event_id);

        if (is_string($input['weight'] ?? null)) {
            $input['weight'] = str_replace(',', '.', trim($input['weight']));
        }

        $data = Validator::make($input, [
            'weight' => ['bail', 'required', 'numeric', 'decimal:0,2', 'between:15,250'],
            'change' => ['nullable', 'boolean'],
            'refuse' => ['nullable', 'boolean'],
        ])->validate();

        return DB::transaction(function () use ($actor, $entry, $data) {
            $event = Event::lockForUpdate()->findOrFail($entry->event_id);
            $this->assertOpen($event);
            $entry = Entry::with(['athlete', 'category', 'enteredCategory'])->lockForUpdate()->findOrFail($entry->id);

            if ($entry->athlete === null || ! in_array($entry->status, self::WEIGHABLE, true)) {
                throw ValidationException::withMessages(['weight' => __('Seul un athlète validé passe à la pesée.')]);
            }

            $weight = (float) $data['weight'];
            // Une correction repart toujours de la catégorie choisie par le club.
            $entered = $entry->enteredCategory ?? $entry->category;
            $entry->enteredCategory()->associate($entered);
            [$decision, $category] = $this->decide($event, $entry, $weight, (bool) ($data['change'] ?? false), (bool) ($data['refuse'] ?? false));
            DrawService::assertNotPublished([$entry->event_category_id, $category->id], 'weight');
            $moved = in_array($decision, [WeighInDecision::MovedUp, WeighInDecision::MovedDown], true);
            $fee = $moved && ! $this->hasPaid($entry) ? $event->category_change_fee : null;
            $before = $entry->status;

            // La nouvelle catégorie n'est acquise qu'une fois les frais payés.
            $entry->category()->associate($fee === null ? $category : $entered);
            $entry->forceFill(['status' => match (true) {
                $decision === WeighInDecision::Refused => EntryStatus::Disqualified,
                $fee !== null => EntryStatus::AwaitingPayment,
                default => EntryStatus::Validated,
            }])->save();
            $weighIn = (new WeighIn)->forceFill([
                'entry_id' => $entry->id, 'event_category_id' => $category->id, 'weighed_by_id' => $actor->id,
                'weight_kg' => $weight, 'decision' => $decision, 'fee_amount' => $fee,
            ]);
            $weighIn->save();
            // Le poids reste dans la pesée : le journal ne garde que la décision.
            $this->audit->record('pesee.'.$decision->value, $actor, $entry, ['avant' => Phrase::french(fn (): string => $entered->label), 'apres' => Phrase::french(fn (): string => $category->label), 'frais' => $fee]);

            if ($decision !== WeighInDecision::Compliant || $before !== EntryStatus::Validated) {
                $this->notifications->toClub($entry->club_id, new InAppNotification(
                    Phrase::of('Pesée : :decision', ['decision' => Phrase::label($decision)]), $fee === null
                        ? Phrase::of(':person · :category · :event', ['person' => $entry->person_name, 'category' => $category->phrase(), 'event' => $event->title])
                        : Phrase::of(':person · :category · :amount FCFA à payer · :event', ['person' => $entry->person_name, 'category' => $category->phrase(), 'amount' => number_format($fee, 0, ',', ' '), 'event' => $event->title]), 'calendar', route('events.show', $event, absolute: false),
                ));
            }

            return $weighIn;
        });
    }

    /** Athlètes à peser ou déjà pesés. @return Builder<Entry> */
    public function entries(User $actor, Event $event): Builder
    {
        $this->authorize($actor, $event->id);

        return Entry::where(['event_id' => $event->id, 'function' => LicenceFunction::Athlete])->whereIn('status', self::WEIGHABLE);
    }

    /** La catégorie ouverte, de même âge et de même sexe, qui correspond à ce poids. */
    public function target(Event $event, Entry $entry, float $weight): ?EventCategory
    {
        $entered = $entry->enteredCategory ?? $entry->category;

        return $event->categories()->where(['age_name' => $entered->age_name, 'sex' => $entered->sex])->get()
            ->first(fn (EventCategory $category): bool => $category->fits($weight));
    }

    /** Les frais se paient une seule fois par athlète et par événement, même si la pesée est corrigée. */
    public function hasPaid(Entry $entry): bool
    {
        return $entry->weighIns()->whereNotNull('paid_at')->exists();
    }

    /** Dès la clôture des engagements, et au plus tard la veille de l'événement. */
    public static function isOpen(Event $event): bool
    {
        return $event->type === EventType::Competition && $event->status === EventStatus::Published && ! $event->isOver()
            && (! $event->acceptsEntries() || $event->starts_on->subDay()->toDateString() <= Event::today());
    }

    /** @return array{WeighInDecision, EventCategory} */
    private function decide(Event $event, Entry $entry, float $weight, bool $change, bool $refuse): array
    {
        $entered = $entry->enteredCategory;

        if ($entered->fits($weight)) {
            return [WeighInDecision::Compliant, $entered];
        }

        if ($refuse) {
            return [WeighInDecision::Refused, $entered];
        }

        $message = match (true) {
            ! $change => __('Poids refusé en :entered : :range.', ['entered' => $entered->label, 'range' => $entered->range()]),
            $event->category_change_fee === null && ! $this->hasPaid($entry) => __('Le président n\'accepte ni surclassement ni sous-classement pour cette compétition.'),
            default => null,
        };
        $target = $this->target($event, $entry, $weight);

        if ($message ??= $target ? null : __('Aucune catégorie ouverte ne correspond à ce poids.')) {
            throw ValidationException::withMessages(['decision' => $message]);
        }

        // Une seule des deux limites est dépassée : le poids est au-dessus, ou en dessous.
        return [! $entered->is_over && $weight > $entered->limit_kg ? WeighInDecision::MovedUp : WeighInDecision::MovedDown, $target];
    }

    private function assertOpen(Event $event): void
    {
        if (! self::isOpen($event)) {
            throw ValidationException::withMessages(['weight' => __('La pesée n\'est pas ouverte : elle commence à la clôture des engagements, ou la veille de l\'événement.')]);
        }
    }

    private function authorize(User $actor, string $eventId): void
    {
        throw_unless($this->access->canRunCompetition($actor, $eventId), AuthorizationException::class, __('Vous n\'êtes pas désigné pour cet événement.'));
    }
}
