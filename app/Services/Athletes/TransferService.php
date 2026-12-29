<?php

namespace App\Services\Athletes;

use App\Enums\TransferStatus;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Federation\LicenceService;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Changement de club (ATH-02) : le club d'origine demande, le club d'arrivée accepte, la fédération valide, la licence en cours suit. */
class TransferService
{
    public function __construct(
        private AccessService $access,
        private LicenceService $licences,
        private AuditLogger $audit,
        private NotificationService $notifications,
    ) {}

    public function request(User $actor, Athlete $athlete, ?string $toClubId): Transfer
    {
        return DB::transaction(function () use ($actor, $athlete, $toClubId) {
            $athlete = Athlete::lockForUpdate()->findOrFail($athlete->id);
            $this->authorize($this->access->canManageAthletes($actor, $athlete->club_id));
            $club = Club::where('active', true)->find($toClubId);

            if (! $club || $club->id === $athlete->club_id) {
                throw ValidationException::withMessages(['to_club_id' => __('Choisissez un autre club actif.')]);
            }

            if ($athlete->pendingTransfer()->exists()) {
                throw ValidationException::withMessages(['to_club_id' => __('Un transfert de cet athlète attend déjà une décision.')]);
            }

            $transfer = (new Transfer)->forceFill([
                'athlete_id' => $athlete->id, 'from_club_id' => $athlete->club_id, 'to_club_id' => $club->id,
                'status' => TransferStatus::AwaitingClub, 'requested_by_club' => ! $this->access->canDecideTransfers($actor),
            ]);
            $transfer->save();
            $this->audit->record('transfert.demande', $actor, $transfer);
            $this->notifications->toClub($transfer->to_club_id, $this->alert($transfer, Phrase::of('Arrivée à accepter')));

            return $transfer;
        });
    }

    /** Première étape : l'accord du club d'arrivée envoie le dossier à la fédération. */
    public function accept(User $actor, Transfer $transfer): Transfer
    {
        $this->authorize($this->access->canAcceptTransfers($actor, $transfer->to_club_id));

        return $this->change($transfer, function (Transfer $transfer) use ($actor) {
            if ($transfer->status !== TransferStatus::AwaitingClub) {
                throw ValidationException::withMessages(['status' => __('Votre club a déjà accepté ce transfert.')]);
            }

            $transfer->forceFill(['status' => TransferStatus::Pending, 'club_accepted_at' => now()])->save();
            $this->audit->record('transfert.accord_club', $actor, $transfer);
            $this->notifications->toFederation($this->alert($transfer, Phrase::of('Transfert à valider')));
            $this->notifications->toClub($transfer->from_club_id, $this->alert($transfer, Phrase::of('Transfert accepté par le club d\'arrivée')));
        });
    }

    /** Seconde étape : l'athlète ne change de club qu'ici. */
    public function approve(User $actor, Transfer $transfer): Transfer
    {
        $this->authorize($this->access->canDecideTransfers($actor));

        return $this->change($transfer, function (Transfer $transfer) use ($actor) {
            if ($transfer->status !== TransferStatus::Pending) {
                throw ValidationException::withMessages(['status' => __('Le club d\'arrivée doit d\'abord accepter ce transfert.')]);
            }

            $athlete = Athlete::lockForUpdate()->findOrFail($transfer->athlete_id);

            if (! $transfer->toClub->active) {
                throw ValidationException::withMessages(['status' => __('Le club d\'arrivée est désactivé.')]);
            }

            $athlete->club()->associate($transfer->toClub)->save();
            $this->licences->followAthlete($actor, $athlete);
            $transfer->forceFill(['status' => TransferStatus::Approved, 'decided_at' => now()])->save();
            $this->audit->record('transfert.validation', $actor, $transfer);
            $this->alertClubs($transfer, Phrase::of('Transfert validé'));
        });
    }

    /** Le club d'arrivée refuse tant qu'il n'a pas accepté, la fédération jusqu'à la fin : la demande est annulée. */
    public function refuse(User $actor, Transfer $transfer, ?string $reason): Transfer
    {
        $reason = Str::squish((string) $reason);

        $federation = $this->access->canDecideTransfers($actor);
        $this->authorize($federation || $this->access->canAcceptTransfers($actor, $transfer->to_club_id));

        return $this->change($transfer, function (Transfer $transfer) use ($actor, $reason, $federation) {
            if (! $federation && $transfer->status !== TransferStatus::AwaitingClub) {
                throw ValidationException::withMessages(['status' => __('Votre club a déjà accepté : la décision revient à la fédération.')]);
            }

            Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate();
            $transfer->forceFill([
                'status' => TransferStatus::Refused, 'refusal_reason' => $reason, 'refused_by_club' => ! $federation, 'decided_at' => now(),
            ])->save();
            $this->audit->record($federation ? 'transfert.refus' : 'transfert.refus_club', $actor, $transfer);
            $this->alertClubs($transfer, $federation ? Phrase::of('Transfert refusé par la fédération') : Phrase::of('Transfert refusé par le club d\'arrivée'));

            // La fédération n'attend une réponse du club que pour ses propres demandes.
            if (! $federation && ! $transfer->requested_by_club) {
                $this->notifications->toFederation($this->alert($transfer, Phrase::of('Transfert refusé par le club d\'arrivée')));
            }
        });
    }

    /** Un responsable voit les départs et les arrivées de son club. @return Builder<Transfer> */
    public function visibleTo(User $actor): Builder
    {
        $clubIds = $this->access->athleteClubIds($actor);

        return Transfer::query()->when($clubIds !== null, fn ($query) => $query->where(
            fn ($query) => $query->whereIn('from_club_id', $clubIds)->orWhereIn('to_club_id', $clubIds)
        ));
    }

    private function change(Transfer $transfer, Closure $change): Transfer
    {
        return DB::transaction(function () use ($transfer, $change) {
            $locked = Transfer::lockForUpdate()->findOrFail($transfer->id);

            if (! $locked->status->isOpen()) {
                throw ValidationException::withMessages(['status' => __('Ce transfert a déjà reçu une décision.')]);
            }

            $change($locked);

            return $locked;
        });
    }

    private function alertClubs(Transfer $transfer, string|Phrase $title): void
    {
        foreach ([$transfer->from_club_id, $transfer->to_club_id] as $clubId) {
            $this->notifications->toClub($clubId, $this->alert($transfer, $title));
        }
    }

    private function alert(Transfer $transfer, string|Phrase $title): InAppNotification
    {
        return new InAppNotification(
            $title, "{$transfer->athlete->full_name} · {$transfer->fromClub->name} → {$transfer->toClub->name}", 'users',
            route('athletes.transfers', ['transfert' => $transfer->id], absolute: false),
        );
    }

    private function authorize(bool $allowed): void
    {
        throw_unless($allowed, AuthorizationException::class, __('Vous n\'avez pas le droit de faire cette action sur ce transfert.'));
    }
}
