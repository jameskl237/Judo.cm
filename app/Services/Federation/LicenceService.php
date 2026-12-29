<?php

namespace App\Services\Federation;

use App\Enums\AccountStatus;
use App\Enums\FeeType;
use App\Enums\LicenceFunction;
use App\Enums\LicenceStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Licence;
use App\Models\Payment;
use App\Models\Season;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use App\Services\Payments\PaymentService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Licences annuelles : demande (ADM-05), paiement (ADM-06), décision (ADM-07).
 * Demandée → payée → validée ou refusée. Une licence refusée se représente sans repayer.
 */
class LicenceService
{
    /** Tarif « jeune » : moins de 15 ans dans l'année civile. */
    private const FULL_FEE_AGE = 15;

    public function __construct(
        private AccessService $access,
        private SettingsService $settings,
        private PaymentService $payments,
        private AuditLogger $audit,
        private NotificationService $notifications,
    ) {}

    /**
     * Pour un athlète : athlete_id. Pour un coach ou un arbitre : club_id et l'e-mail de son compte.
     *
     * @param  array<string, mixed>  $input
     */
    public function request(User $actor, array $input): Licence
    {
        $data = Validator::make($input, [
            'function' => ['required', Rule::enum(LicenceFunction::class)],
            'athlete_id' => ['nullable', 'required_if:function,athlete', 'string', 'exists:athletes,id'],
            'club_id' => ['nullable', 'required_unless:function,athlete', 'string', 'exists:clubs,id'],
            'email' => ['nullable', 'required_unless:function,athlete', 'email'],
        ], [
            'required_if' => __('Choisissez un athlète.'),
            'required_unless' => __('Le champ :attribute est obligatoire.'),
        ])->validate();
        $function = LicenceFunction::from($data['function']);
        $athlete = $function === LicenceFunction::Athlete ? Athlete::findOrFail($data['athlete_id']) : null;
        $club = $athlete ? $athlete->club : Club::findOrFail($data['club_id']);

        // Le droit sur le club d'abord : rien n'est révélé sur un compte à une personne non autorisée.
        $this->authorize($this->access->canManageLicences($actor, $club->id));
        $user = $athlete ? null : $this->findStaff($function, $club, $data['email']);
        $holder = $athlete ? ['athlete_id' => $athlete->id] : ['user_id' => $user->id, 'function' => $function];
        $field = $athlete ? 'athlete_id' : 'email';

        if (! $club->active) {
            throw ValidationException::withMessages([$field => __('Ce club est désactivé.')]);
        }

        $season = $this->settings->currentSeason()
            ?? throw ValidationException::withMessages(['function' => __('Aucune saison n\'est ouverte.')]);
        $amount = $this->amount($season, $function, $athlete);
        $duplicate = fn () => ValidationException::withMessages([$field => __('Cette personne a déjà une licence ou une demande pour la saison :season.', ['season' => $season->name])]);
        throw_if(Licence::where('season_id', $season->id)->where($holder)->exists(), $duplicate);

        try {
            return DB::transaction(function () use ($actor, $season, $club, $function, $holder, $amount) {
                $licence = (new Licence)->forceFill([
                    ...$holder, 'season_id' => $season->id, 'club_id' => $club->id, 'function' => $function, 'amount' => $amount,
                    // Un tarif nul n'a rien à encaisser.
                    'status' => $amount === 0 ? LicenceStatus::Paid : LicenceStatus::Requested,
                ]);
                $licence->save();
                $this->audit->record('licence.demande', $actor, $licence);

                return $licence;
            });
        } catch (UniqueConstraintViolationException) {
            throw $duplicate();
        }
    }

    /** @param array<string, mixed> $input */
    public function pay(User $actor, Licence $licence, #[SensitiveParameter] array $input, ?string $idempotencyKey = null): Payment
    {
        $this->authorize($this->access->canManageLicences($actor, $licence->club_id));

        return $this->payments->start($actor, $licence, $input, $idempotencyKey);
    }

    /** Appelé par la confirmation d'un paiement, jamais par une personne. */
    public function markAsPaid(Licence $licence): void
    {
        DB::transaction(function () use ($licence) {
            $licence = Licence::lockForUpdate()->findOrFail($licence->id);

            if ($licence->status !== LicenceStatus::Requested) {
                // Deux paiements confirmés pour la même licence : à rembourser par la fédération.
                $this->audit->record('licence.paiement_en_double', null, $licence);

                return;
            }

            $licence->forceFill(['status' => LicenceStatus::Paid])->save();
            $this->audit->record('licence.payee', null, $licence);
            $this->notifications->toFederation($this->alert($licence, Phrase::of('Licence à valider'), "{$licence->holder_name} · {$licence->club->name}"));
        });
    }

    public function approve(User $actor, Licence $licence): Licence
    {
        $this->authorize($this->access->canDecideLicences($actor));

        return $this->transition($licence, LicenceStatus::Paid, function (Licence $licence) use ($actor) {
            $licence->forceFill([
                'status' => LicenceStatus::Validated, 'validated_at' => now(), 'refusal_reason' => null,
                'number' => $this->nextNumber($licence->season),
            ])->save();
            $this->audit->record('licence.validation', $actor, $licence, ['numero' => $licence->number]);
            $this->notifications->toClub($licence->club_id, $this->alert($licence, Phrase::of('Licence validée'), "{$licence->holder_name} · {$licence->number}"));
        });
    }

    public function refuse(User $actor, Licence $licence, ?string $reason): Licence
    {
        $this->authorize($this->access->canDecideLicences($actor));
        $reason = Str::squish((string) $reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate();

        return $this->transition($licence, LicenceStatus::Paid, function (Licence $licence) use ($actor, $reason) {
            $licence->forceFill(['status' => LicenceStatus::Refused, 'refusal_reason' => $reason])->save();
            $this->audit->record('licence.refus', $actor, $licence);
            $this->notifications->toClub($licence->club_id, $this->alert($licence, Phrase::of('Licence refusée'), "{$licence->holder_name} · {$reason}"));
        });
    }

    /** Le club a corrigé le dossier : la demande repart en validation, déjà payée. */
    public function resubmit(User $actor, Licence $licence): Licence
    {
        $this->authorize($this->access->canManageLicences($actor, $licence->club_id));

        return $this->transition($licence, LicenceStatus::Refused, function (Licence $licence) use ($actor) {
            $licence->forceFill(['status' => LicenceStatus::Paid])->save();
            $this->audit->record('licence.nouvelle_presentation', $actor, $licence);
            $this->notifications->toFederation($this->alert($licence, Phrase::of('Licence représentée'), "{$licence->holder_name} · {$licence->club->name}"));
        });
    }

    /** Après un transfert validé : la licence de la saison suit l'athlète, les anciennes restent à leur club. */
    public function followAthlete(User $actor, Athlete $athlete): void
    {
        $this->authorize($this->access->canDecideLicences($actor));
        $licence = $athlete->currentLicence()->lockForUpdate()->first();

        if ($licence && $licence->club_id !== $athlete->club_id) {
            $licence->forceFill(['club_id' => $athlete->club_id])->save();
            $this->audit->record('licence.changement_club', $actor, $licence);
        }
    }

    /** @return Builder<Licence> */
    public function managedBy(User $actor): Builder
    {
        $clubIds = $this->access->licenceClubIds($actor);

        return Licence::query()->when($clubIds !== null, fn ($query) => $query->whereIn('club_id', $clubIds));
    }

    private function alert(Licence $licence, string|Phrase $title, string|Phrase $body): InAppNotification
    {
        return new InAppNotification($title, $body, 'card', route('licences', ['licence' => $licence->id], absolute: false));
    }

    private function transition(Licence $licence, LicenceStatus $from, Closure $change): Licence
    {
        return DB::transaction(function () use ($licence, $from, $change) {
            $locked = Licence::lockForUpdate()->findOrFail($licence->id);

            if ($locked->status !== $from || $locked->season->isOver()) {
                throw ValidationException::withMessages(['status' => __('Cette licence est « :current_status » : l\'action n\'est plus possible.', ['current_status' => $locked->currentStatus()->label()])]);
            }

            $change($locked);

            return $locked;
        });
    }

    private function findStaff(LicenceFunction $function, Club $club, string $email): User
    {
        $role = $function === LicenceFunction::Coach ? Role::Coach : Role::Referee;
        $user = User::with('roleAssignments')->where('email', Str::lower(trim($email)))->where('status', '!=', AccountStatus::Disabled)->first();
        $assignment = $user?->roleAssignments->firstWhere('role', $role);

        // Un coach rattaché à un autre club n'est pas « de ce club » ; un arbitre n'a pas de club.
        if (! $assignment || ($role === Role::Coach && $assignment->scope_id !== null && $assignment->scope_id !== $club->id)) {
            throw ValidationException::withMessages([
                'email' => __('Aucun compte « :role » disponible avec cette adresse. La fédération crée ces comptes.', ['role' => $role->label()]),
            ]);
        }

        return $user;
    }

    private function amount(Season $season, LicenceFunction $function, ?Athlete $athlete): int
    {
        $type = match ($function) {
            LicenceFunction::Athlete => Athlete::sportingAge($athlete->birth_date) < self::FULL_FEE_AGE ? FeeType::YouthLicence : FeeType::AthleteLicence,
            LicenceFunction::Coach => FeeType::CoachLicence,
            LicenceFunction::Referee => FeeType::RefereeLicence,
        };

        return $season->fees()->where(['type' => $type, 'active' => true])->value('amount')
            ?? throw ValidationException::withMessages(['function' => __('Le tarif « :type » n\'est pas encore ouvert pour cette saison.', ['type' => $type->label()])]);
    }

    /** CMR-26-00001 : année de début de saison, puis un compteur protégé par le verrou de la saison. */
    private function nextNumber(Season $season): string
    {
        Season::lockForUpdate()->findOrFail($season->id);
        $prefix = 'CMR-'.$season->starts_on->format('y').'-';
        $last = Licence::where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');

        return $prefix.sprintf('%05d', $last ? (int) substr($last, strlen($prefix)) + 1 : 1);
    }

    private function authorize(bool $allowed): void
    {
        throw_unless($allowed, AuthorizationException::class, __('Vous n\'avez pas le droit de faire cette action sur cette licence.'));
    }
}
