<?php

namespace App\Services\Identity;

use App\Models\User;

/** Le menu n'affiche que les écrans existants et permis à ce compte. */
class Navigation
{
    private const GROUPS = [
        'Espace' => [
            ['dashboard', 'Tableau de bord', 'home', 'dashboard', null],
            ['my-athlete', 'Ma fiche', 'user', 'my-athlete', 'own-athlete'],
            ['designations', 'Mes désignations', 'calendar', ['designations', 'events.weigh-ins'], 'view-designations'],
            ['licences', 'Licences', 'card', ['licences', 'licences.create'], 'manage-licences'],
            ['licences.check', 'Vérifier une licence', 'qr', 'licences.check', 'verify-licences'],
            ['clubs', 'Clubs', 'club', 'clubs*', 'manage-clubs'],
            ['athletes', 'Athlètes', 'users', ['athletes', 'athletes.create', 'athletes.edit'], 'manage-athletes'],
            ['athletes.transfers', 'Transferts', 'swap', 'athletes.transfer*', 'manage-athletes'],
            ['events', 'Événements', 'calendar', ['events', 'events.*'], 'manage-entries'],
            ['payments', 'Paiements', 'cash', 'payments', 'manage-licences'],
            ['announcements', 'Annonces', 'megaphone', 'announcements', 'send-announcements'],
        ],
        'Administration' => [
            ['accounts', 'Comptes et rôles', 'user', 'accounts*', 'manage-accounts'],
            ['audit', 'Journal', 'journal', 'audit', 'view-audit'],
            ['settings', 'Paramètres', 'settings', 'settings', 'view-settings'],
        ],
    ];

    /** @return array<string, list<array{route: string, label: string, icon: string, pattern: string|list<string>}>> */
    public static function for(User $user): array
    {
        $groups = [];

        foreach (self::GROUPS as $group => $items) {
            foreach ($items as [$route, $label, $icon, $pattern, $ability]) {
                if ($ability === null || $user->can($ability)) {
                    $groups[__($group)][] = ['route' => $route, 'label' => __($label), 'icon' => $icon, 'pattern' => $pattern];
                }
            }
        }

        return $groups;
    }
}
