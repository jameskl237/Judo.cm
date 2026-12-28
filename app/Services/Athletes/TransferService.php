<?php

namespace App\Services\Athletes;

use App\Enums\TransferStatus;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\InAppNotification;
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

/** Changement de club (ATH-02) : le club d'origine demande, la fédération décide, la licence en cours suit. */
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
                throw ValidationException::withMessages(['to_club_id' => 'Choisissez un autre club actif.']);
            }

            if ($athlete->pendingTransfer()->exists()) {
                throw ValidationException::withMessages(['to_club_id' => 'Un transfert de cet athlète attend déjà une décision.']);
            }

            $transfer = (new Transfer)->forceFill([
                'athlete_id' => $athlete->id, 'from_club_id' => $athlete->club_id, 'to_club_id' => $club->id,
                'status' => TransferStatus::Pending, 'requested_by_club' => ! $this->access->canDecideTransfers($actor),
            ]);
            $transfer->save();
            $this->audit->record('transfert.demande', $actor, $transfer);
            $this->notifications->toFederation($this->alert($transfer, 'Transfert à valider'));

            return $transfer;
        });
    }

    public function approve(User $actor, Transfer $transfer): Transfer
    {
        return $this->decide($actor, $transfer, function (Transfer $transfer) use ($actor) {
            $athlete = Athlete::lockForUpdate()->findOrFail($transfer->athlete_id);

            if (! $transfer->toClub->active) {
                throw ValidationException::withMessages(['status' => "Le club d'arrivée est désactivé."]);
            }

            $athlete->club()->associate($transfer->toClub)->save();
            $this->licences->followAthlete($actor, $athlete);
            $transfer->forceFill(['status' => TransferStatus::Approved]);
            $this->audit->record('transfert.validation', $actor, $transfer);
        });
    }

    public function refuse(User $actor, Transfer $transfer, ?string $reason): Transfer
    {
        $reason = Str::squish((string) $reason);

        return $this->decide($actor, $transfer, function (Transfer $transfer) use ($actor, $reason) {
            Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate();
            $transfer->forceFill(['status' => TransferStatus::Refused, 'refusal_reason' => $reason]);
            $this->audit->record('transfert.refus', $actor, $transfer);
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

    private function decide(User $actor, Transfer $transfer, Closure $change): Transfer
    {
        $this->authorize($this->access->canDecideTransfers($actor));

        return DB::transaction(function () use ($transfer, $change) {
            $locked = Transfer::lockForUpdate()->findOrFail($transfer->id);

            if ($locked->status !== TransferStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Ce transfert a déjà reçu une décision.']);
            }

            $change($locked);
            $locked->forceFill(['decided_at' => now()])->save();

            foreach ([$locked->from_club_id, $locked->to_club_id] as $clubId) {
                $this->notifications->toClub($clubId, $this->alert($locked, 'Transfert '.Str::lower($locked->status->label())));
            }

            return $locked;
        });
    }

    private function alert(Transfer $transfer, string $title): InAppNotification
    {
        return new InAppNotification(
            $title, "{$transfer->athlete->full_name} · {$transfer->fromClub->name} → {$transfer->toClub->name}", 'users',
            route('athletes.transfers', ['transfert' => $transfer->id], absolute: false),
        );
    }

    private function authorize(bool $allowed): void
    {
        throw_unless($allowed, AuthorizationException::class, "Vous n'avez pas le droit de faire cette action sur ce transfert.");
    }
}
