<?php

namespace App\Services\Identity;

use App\Enums\AccessLevel;
use App\Enums\Module;
use App\Enums\Role;
use App\Enums\ScopeType;
use App\Models\User;

/** Un rôle donne une permission, un périmètre la limite (conception, chapitre 10). */
class AccessService
{
    /**
     * Pour « contribuer », l'appelant doit préciser le périmètre concerné :
     * le club, l'événement ou, pour ScopeType::Own, le compte propriétaire.
     */
    public function allows(
        User $user,
        Module $module,
        AccessLevel $required,
        ?ScopeType $scopeType = null,
        ?string $scopeId = null,
    ): bool {
        if (! $user->isActive()) {
            return false;
        }

        foreach ($user->roleAssignments as $assignment) {
            $level = $assignment->role->level($module);

            if ($level->value < $required->value) {
                continue;
            }

            if ($required === AccessLevel::View) {
                return true;
            }

            // Le staff ne gère la compétition et sa vidéo que pour les événements où il est désigné.
            $limited = $level === AccessLevel::Contribute
                || ($assignment->role === Role::TechnicalStaff && in_array($module, [Module::Competition, Module::Video], true));

            if (! $limited) {
                return true;
            }

            $ownedId = $assignment->scope_type === ScopeType::Own ? $user->id : $assignment->scope_id;

            if ($scopeId !== null && $assignment->scope_type === $scopeType && $ownedId === $scopeId) {
                return true;
            }
        }

        return false;
    }

    public function canManageAccounts(User $actor): bool
    {
        return $this->allows($actor, Module::Admin, AccessLevel::Manage);
    }

    public function canManageClubs(User $actor): bool
    {
        return $this->allows($actor, Module::Admin, AccessLevel::Manage);
    }

    /** ATH-01 : la fédération gère tous les athlètes, un responsable ceux de son club. */
    public function canManageAthletes(User $actor, string $clubId): bool
    {
        return $this->allows($actor, Module::Athletes, AccessLevel::Contribute, ScopeType::Club, $clubId);
    }

    /** Conception, chapitre 10 : l'athlète consulte sa fiche et change sa photo, rien d'autre. */
    public function canManageOwnPhoto(User $actor, ?string $athleteUserId): bool
    {
        return $this->allows($actor, Module::Athletes, AccessLevel::Contribute, ScopeType::Own, $athleteUserId);
    }

    /** EVT-01 et EVT-08 : la fédération crée les événements et valide les engagements. */
    public function canManageEvents(User $actor): bool
    {
        return $this->allows($actor, Module::Events, AccessLevel::Manage);
    }

    /** EVT-09 : le président désigne le staff et les arbitres ; un agent ne le fait pas à sa place. */
    public function canDesignate(User $actor): bool
    {
        return $this->canManageEvents($actor) && ($actor->hasRole(Role::President) || $actor->hasRole(Role::Administrator));
    }

    /** Surclassement et sous-classement : la même réserve que pour les désignations. */
    public function canDecideCategoryChanges(User $actor): bool
    {
        return $this->canDesignate($actor);
    }

    /** EVT-10, CMP-06 à CMP-14 : le staff désigné pour cet événement, et la fédération. */
    public function canRunCompetition(User $actor, string $eventId): bool
    {
        return $this->allows($actor, Module::Competition, AccessLevel::Manage, ScopeType::Event, $eventId);
    }

    /** VID-01 : le staff désigné pour cet événement, et l'administrateur. L'agent et le président n'ont que « contribuer ». */
    public function canBroadcast(User $actor, string $eventId): bool
    {
        return $this->allows($actor, Module::Video, AccessLevel::Manage, ScopeType::Event, $eventId);
    }

    /** VID-10 : le droit à l'image se traite à la fédération, pas dans la salle. */
    public function canWithdrawVideos(User $actor): bool
    {
        return $this->allows($actor, Module::Admin, AccessLevel::Manage);
    }

    /** ACA-01 : l'expert, le staff technique et l'administrateur écrivent des contenus. */
    public function canWriteContents(User $actor): bool
    {
        return $this->allows($actor, Module::Academy, AccessLevel::Manage);
    }

    /** ACA-03 : un expert ne valide pas ; le staff technique, ou l'administrateur, le fait. */
    public function canReviewContents(User $actor): bool
    {
        return $this->canWriteContents($actor) && ($actor->hasRole(Role::TechnicalStaff) || $actor->hasRole(Role::Administrator));
    }

    /** ACA-04 à ACA-07 : le staff technique et l'administrateur règlent les passages de DAN. */
    public function canManageExams(User $actor): bool
    {
        return $this->canReviewContents($actor);
    }

    /** ACA-05 : le club de l'athlète, la fédération, ou l'athlète lui-même. */
    public function canApplyToExam(User $actor, string $clubId, ?string $athleteUserId): bool
    {
        return $this->canManageEntries($actor, $clubId)
            || ($athleteUserId === $actor->id && $this->allows($actor, Module::Academy, AccessLevel::Contribute, ScopeType::Own, $athleteUserId));
    }

    /** BOU-01 et BOU-05 : le président et l'administrateur ; un agent consulte. */
    public function canManageShop(User $actor): bool
    {
        return $this->allows($actor, Module::Shop, AccessLevel::Manage);
    }

    /** BOU-02 : le client, l'athlète, l'arbitre et le responsable de club achètent ; le staff et l'agent consultent. */
    public function canOrder(User $actor): bool
    {
        return $actor->isActive() && $actor->roleAssignments->contains(
            fn ($assignment) => $assignment->role->level(Module::Shop)->value >= AccessLevel::Contribute->value
        );
    }

    /** BOU-02 : les clubs pour lesquels ce responsable commande. @return list<string> */
    public function shopClubIds(User $actor): array
    {
        return array_values($actor->isActive() ? $actor->roleAssignments->where('role', Role::ClubManager)->where('scope_type', ScopeType::Club)
            ->pluck('scope_id')->filter()->unique()->all() : []);
    }

    /** Toutes les commandes : le président les traite, l'agent les consulte avec les paiements. */
    public function canViewOrders(User $actor): bool
    {
        return $this->canManageShop($actor) || ($this->allows($actor, Module::Shop, AccessLevel::View) && $this->canManageAccounts($actor));
    }

    /** CMP-01 à CMP-04 : la fédération tire et publie ; le staff désigné ne gère que les combats. */
    public function canManageDraws(User $actor): bool
    {
        return $this->allows($actor, Module::Competition, AccessLevel::Manage);
    }

    public function hasDesignations(User $actor): bool
    {
        return $actor->isActive() && $actor->roleAssignments->contains(
            fn ($assignment) => $assignment->scope_type === ScopeType::Event && $assignment->scope_id !== null
        );
    }

    /** EVT-03 à EVT-05 : un responsable n'engage que pour son club. */
    public function canManageEntries(User $actor, string $clubId): bool
    {
        return $this->allows($actor, Module::Events, AccessLevel::Contribute, ScopeType::Club, $clubId);
    }

    /** ADM-05 et ADM-06 : la fédération pour tous, un responsable pour son club. */
    public function canManageLicences(User $actor, string $clubId): bool
    {
        return $this->allows($actor, Module::Admin, AccessLevel::Contribute, ScopeType::Club, $clubId);
    }

    /** ADM-11 */
    public function canSendAnnouncements(User $actor): bool
    {
        return $this->allows($actor, Module::Admin, AccessLevel::Manage);
    }

    /** ADM-12 : le journal contient des données de comptes, réservées à la fédération. */
    public function canViewAudit(User $actor): bool
    {
        return $this->allows($actor, Module::Admin, AccessLevel::Manage);
    }

    /** ADM-07 : seule la fédération valide ou refuse. */
    public function canDecideLicences(User $actor): bool
    {
        return $this->allows($actor, Module::Admin, AccessLevel::Manage);
    }

    /** ATH-02 : l'accord du club d'arrivée ne vient que de son responsable, jamais de la fédération à sa place. */
    public function canAcceptTransfers(User $actor, string $clubId): bool
    {
        return $this->canManageAthletes($actor, $clubId) && $actor->roleAssignments->contains(
            fn ($assignment) => $assignment->role === Role::ClubManager && $assignment->scope_type === ScopeType::Club && $assignment->scope_id === $clubId
        );
    }

    /** ATH-02 : après cet accord, seule la fédération valide un changement de club. */
    public function canDecideTransfers(User $actor): bool
    {
        return $this->allows($actor, Module::Athletes, AccessLevel::Manage);
    }

    /** Contrôle sur place : fédération, staff technique et responsables de club. */
    public function canVerifyLicences(User $actor): bool
    {
        return $this->allows($actor, Module::Admin, AccessLevel::View);
    }

    /** @return list<string>|null les clubs dont ce compte gère les athlètes ; null : tous */
    public function athleteClubIds(User $actor): ?array
    {
        return $this->clubIds($actor, Module::Athletes);
    }

    /** @return list<string>|null les clubs dont ce compte gère les licences ; null : tous */
    public function licenceClubIds(User $actor): ?array
    {
        return $this->clubIds($actor, Module::Admin);
    }

    /** @return list<string>|null les clubs que ce compte peut engager ; null : tous */
    public function eventClubIds(User $actor): ?array
    {
        return $this->clubIds($actor, Module::Events);
    }

    /** @return list<string>|null */
    private function clubIds(User $actor, Module $module): ?array
    {
        if ($this->allows($actor, $module, AccessLevel::Manage)) {
            return null;
        }

        return array_values($actor->roleAssignments->where('scope_type', ScopeType::Club)->pluck('scope_id')
            ->filter(fn (?string $id): bool => $id !== null && $this->allows($actor, $module, AccessLevel::Contribute, ScopeType::Club, $id))
            ->unique()->all());
    }

    /** ADM-09 : la fédération consulte les paramètres, seul un administrateur les modifie. */
    public function canConfigure(User $actor): bool
    {
        return $actor->isActive() && $actor->hasRole(Role::Administrator);
    }

    /** Seul un administrateur touche aux comptes fédéraux ; personne ne gère son propre compte ici. */
    public function canManageAccount(User $actor, User $target): bool
    {
        return $this->canManageAccounts($actor)
            && ! $actor->is($target)
            && ($actor->hasRole(Role::Administrator) || ! $target->isFederal());
    }

    /** @return list<Role> */
    public function assignableRoles(User $actor): array
    {
        if (! $this->canManageAccounts($actor)) {
            return [];
        }

        return array_values(array_filter(
            Role::cases(),
            fn (Role $role): bool => $actor->hasRole(Role::Administrator) || ! $role->isFederal(),
        ));
    }
}
