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
