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

            // Le staff ne gère la compétition que pour les événements où il est désigné.
            $limited = $level === AccessLevel::Contribute
                || ($assignment->role === Role::TechnicalStaff && $module === Module::Competition);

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

    /** ATH-02 : seule la fédération valide un changement de club. */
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
