<?php

namespace App\Services\Identity;

use App\Models\User;
use Illuminate\Support\Str;

/** Le menu n'affiche que les écrans existants et permis à ce compte. */
class Navigation
{
    private const GROUPS = [
        'Espace' => [
            ['dashboard', 'Tableau de bord', 'home', 'dashboard', null, 'L\'essentiel et ce qui vous attend'],
            ['my-athlete', 'Ma fiche', 'user', 'my-athlete', 'own-athlete', 'Votre photo, votre grade et votre club'],
            ['designations', 'Mes désignations', 'calendar', ['designations', 'events.weigh-ins'], 'view-designations', 'Les événements où vous êtes attendu'],
            ['licences', 'Licences', 'card', ['licences', 'licences.create'], 'manage-licences', 'Demander, payer et suivre les licences'],
            ['licences.check', 'Vérifier une licence', 'qr', 'licences.check', 'verify-licences', 'Contrôler une carte sur place'],
            ['clubs', 'Clubs', 'club', 'clubs*', 'manage-clubs', 'Les clubs et leurs responsables'],
            ['athletes', 'Athlètes', 'users', ['athletes', 'athletes.create', 'athletes.edit'], 'manage-athletes', 'Les fiches des judokas'],
            ['athletes.transfers', 'Transferts', 'swap', 'athletes.transfer*', 'manage-athletes', 'Passer un athlète d\'un club à un autre'],
            ['events', 'Événements', 'calendar', ['events', 'events.*'], 'manage-entries', 'Compétitions, engagements et résultats'],
            ['rankings', 'Classement national', 'medal', ['rankings', 'rankings.*'], null, 'Consulter et imprimer le classement des athlètes, clubs et régions'],
            ['dan', 'Passages de DAN', 'medal', ['dan', 'dan.*'], 'view-exams', 'Conditions, inscriptions et dossiers des candidats'],
            ['academy.manage', 'Contenus', 'book', ['academy.manage', 'academy.create', 'academy.edit'], 'write-contents', 'Écrire, valider et publier les contenus'],
            ['academy', 'Académie', 'video', ['academy', 'academy.show'], null, 'Les vidéos et documents des experts'],
            ['shop', 'Boutique', 'bag', ['shop', 'shop.*'], null, 'Judogis, ceintures et dossards de la fédération'],
            ['orders', 'Commandes', 'box', ['orders', 'orders.*'], 'view-orders', 'Suivre et payer les achats de la boutique'],
            ['payments', 'Paiements', 'cash', 'payments', 'manage-licences', 'Les reçus et les paiements en attente'],
            ['announcements', 'Annonces', 'megaphone', 'announcements', 'send-announcements', 'Écrire aux clubs, arbitres ou régions'],
        ],
        'Administration' => [
            ['accounts', 'Comptes et rôles', 'user', 'accounts*', 'manage-accounts', 'Inviter une personne, choisir ses droits'],
            ['audit', 'Journal', 'journal', 'audit', 'view-audit', 'Qui a fait quoi, et quand'],
            ['settings', 'Paramètres', 'settings', 'settings', 'view-settings', 'Tarifs, saisons, catégories et grades'],
        ],
    ];

    /**
     * Les pages ouvertes à tous, dans l'ordre d'une visite : le combat du jour, puis les dates, les personnes et les archives.
     *
     * @return list<array{route: string, label: string, icon: string, hint: string}>
     */
    public static function visitor(): array
    {
        return [
            ['route' => 'live', 'label' => __('Direct'), 'icon' => 'video', 'hint' => __('Les combats du jour, le score et l’image de chaque tatami filmé.')],
            ['route' => 'calendar', 'label' => __('Calendrier'), 'icon' => 'calendar', 'hint' => __('Les dates, les engagés, les tirages et l’ordre de passage.')],
            ['route' => 'judokas', 'label' => __('Judokas'), 'icon' => 'users', 'hint' => __('La fiche de chaque athlète : club, grade, médailles et combats.')],
            ['route' => 'rankings', 'label' => __('Classement'), 'icon' => 'medal', 'hint' => __('Les athlètes par catégorie, les clubs et les régions.')],
            ['route' => 'videos', 'label' => __('Vidéos'), 'icon' => 'video', 'hint' => __('Les combats déjà filmés, à revoir et à partager.')],
            ['route' => 'academy', 'label' => __('Académie'), 'icon' => 'book', 'hint' => __('Techniques, katas et documents des experts, par grade.')],
            ['route' => 'shop', 'label' => __('Boutique'), 'icon' => 'bag', 'hint' => __('Judogis, ceintures et dossards de la fédération')],
        ];
    }

    /** Barre du bas sur téléphone, du plus utile au moins utile. Les écrans publics complètent les comptes simples. */
    private const SHORTCUTS = ['licences', 'events', 'athletes', 'designations', 'my-athlete', 'licences.check', 'academy.manage', 'orders'];

    /** L'écran d'où l'on vient, quand ce n'est pas une entrée du menu. */
    private const PARENTS = [
        'athletes.*' => 'athletes', 'licences.create' => 'licences', 'clubs.*' => 'clubs', 'accounts.*' => 'accounts',
        'dan.*' => 'dan', 'shop.*' => 'shop', 'orders.*' => 'orders', 'academy.create' => 'academy.manage', 'academy.edit' => 'academy.manage', 'events.create' => 'events', 'events.show' => 'events', 'events.*' => 'events.show',
    ];

    /** @return array<string, list<array{route: string, label: string, icon: string, pattern: string|list<string>, hint: string}>> */
    public static function for(User $user): array
    {
        $groups = [];

        foreach (self::GROUPS as $group => $items) {
            foreach ($items as [$route, $label, $icon, $pattern, $ability, $hint]) {
                if ($ability === null || $user->can($ability)) {
                    $groups[__($group)][] = ['route' => $route, 'label' => __($label), 'icon' => $icon, 'pattern' => $pattern, 'hint' => __($hint)];
                }
            }
        }

        return $groups;
    }

    /** @return list<array{route: string, label: string, icon: string, pattern: string|list<string>}> */
    public static function shortcuts(User $user): array
    {
        return collect(self::for($user))->flatten(1)->whereIn('route', self::SHORTCUTS)
            ->sortBy(fn (array $link): int => (int) array_search($link['route'], self::SHORTCUTS, true))
            ->push(
                ['route' => 'calendar', 'label' => __('Calendrier'), 'icon' => 'calendar', 'pattern' => 'calendar*'],
                ['route' => 'judokas', 'label' => __('Judokas'), 'icon' => 'search', 'pattern' => ['judokas*', 'search']],
            )->take(3)->values()->all();
    }

    /**
     * Lien de retour du téléphone : l'écran parent, sinon « Plus » pour un écran absent de la barre du bas.
     *
     * @return array{url: string, label: string}|null
     */
    public static function back(User $user): ?array
    {
        $current = request()->route()?->getName();
        $links = collect(self::for($user))->flatten(1)->keyBy('route');

        if ($current === null || in_array($current, ['dashboard', 'menu', ...array_column(self::shortcuts($user), 'route')], true)) {
            return null;
        }

        $parent = $links->has($current) ? null : collect(self::PARENTS)->first(fn (string $route, string $pattern): bool => Str::is($pattern, $current));

        if ($parent === 'events.show' && $links->has('events')) {
            return ['url' => route('events.show', request()->route('event')), 'label' => __('Événement')];
        }

        $parent = $links->get($parent === 'events.show' ? 'designations' : $parent);

        return $parent ? ['url' => route($parent['route']), 'label' => $parent['label']] : ['url' => route('menu'), 'label' => __('Plus')];
    }
}
