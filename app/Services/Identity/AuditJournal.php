<?php

namespace App\Services\Identity;

use App\Models\Announcement;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\LearningContent;
use App\Models\Licence;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Season;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Lecture du journal d'audit (ADM-12). */
class AuditJournal
{
    /** Début du code de l'action => type affiché. */
    public const TYPES = [
        'auth' => 'Connexion', 'compte' => 'Compte', 'club' => 'Club', 'athlete' => 'Athlète', 'licence' => 'Licence', 'transfert' => 'Transfert',
        'evenement' => 'Événement', 'engagement' => 'Engagement', 'designation' => 'Désignation', 'pesee' => 'Pesée', 'accreditation' => 'Accréditation', 'tirage' => 'Tirage', 'combats' => 'Combats', 'direct' => 'Direct vidéo', 'video' => 'Vidéo', 'contenu' => 'Contenu technique', 'passage' => 'Passage de DAN', 'boutique' => 'Boutique',
        'paiement' => 'Paiement', 'annonce' => 'Annonce', 'saison' => 'Saison', 'tarifs' => 'Tarifs', 'parametres' => 'Paramètres',
    ];

    private const LABELS = [
        'auth.connexion' => 'Connexion', 'auth.echec' => 'Connexion refusée',
        'compte.inscription' => 'Compte créé', 'compte.invitation' => 'Compte invité', 'compte.activation' => 'Compte activé',
        'compte.administrateur_console' => 'Administrateur créé par la console', 'compte.acces_reinitialise' => 'Accès réinitialisé',
        'compte.club_rattache' => 'Responsable rattaché au club', 'compte.desactivation' => 'Compte désactivé', 'compte.reactivation' => 'Compte réactivé',
        'compte.double_authentification' => 'Double authentification modifiée', 'compte.mot_de_passe_change' => 'Mot de passe changé',
        'compte.mot_de_passe_reinitialise' => 'Mot de passe réinitialisé', 'compte.roles' => 'Rôles modifiés', 'compte.photo' => 'Photo du compte modifiée',
        'club.creation' => 'Club créé', 'club.modification' => 'Club modifié', 'club.desactivation' => 'Club désactivé', 'club.reactivation' => 'Club réactivé',
        'athlete.creation' => 'Athlète créé', 'athlete.modification' => 'Athlète modifié', 'athlete.compte' => 'Compte de l\'athlète modifié',
        'licence.demande' => 'Licence demandée', 'licence.payee' => 'Licence payée', 'licence.validation' => 'Licence validée', 'licence.refus' => 'Licence refusée',
        'licence.nouvelle_presentation' => 'Licence représentée', 'licence.paiement_en_double' => 'Licence payée deux fois',
        'licence.changement_club' => 'Licence passée au nouveau club',
        'transfert.demande' => 'Transfert demandé', 'transfert.accord_club' => 'Transfert accepté par le club d\'arrivée', 'transfert.refus_club' => 'Transfert refusé par le club d\'arrivée',
        'transfert.validation' => 'Transfert validé', 'transfert.refus' => 'Transfert refusé',
        'evenement.creation' => 'Événement créé', 'evenement.modification' => 'Événement modifié', 'evenement.publication' => 'Événement publié',
        'evenement.surclassement' => 'Surclassement : décision du président', 'evenement.annulation' => 'Événement annulé', 'evenement.niveau' => 'Niveau de la compétition modifié', 'evenement.liste_publiee' => 'Liste des engagés publiée',
        'evenement.rappel_limite' => 'Rappel avant la date limite', 'evenement.rappel_jour' => 'Rappel du jour de l\'événement',
        'engagement.demande' => 'Engagement demandé', 'engagement.validation' => 'Engagement validé', 'engagement.refus' => 'Engagement refusé', 'engagement.retrait' => 'Engagement retiré',
        'engagement.paye' => 'Engagement payé', 'engagement.paiement_a_rembourser' => 'Frais d\'engagement à rembourser',
        'accreditation.impression' => 'Badges imprimés', 'accreditation.relance' => 'Photos de badge demandées',
        'designation.ajout' => 'Désignation ajoutée', 'designation.retrait' => 'Désignation retirée',
        'pesee.compliant' => 'Pesée conforme', 'pesee.moved_up' => 'Pesée : surclassement', 'pesee.moved_down' => 'Pesée : sous-classement',
        'pesee.refused' => 'Pesée : refusé, hors catégorie', 'pesee.frais_payes' => 'Frais de surclassement payés', 'pesee.paiement_a_rembourser' => 'Frais de surclassement à rembourser',
        'tirage.criteres' => 'Critères de tirage modifiés', 'tirage.generation' => 'Tirage effectué', 'tirage.publication' => 'Tirage publié', 'tirage.retrait' => 'Tirage publié retiré',
        'combats.reglages' => 'Réglages des combats modifiés', 'combats.repartition' => 'Combats répartis', 'combats.deplacement' => 'Combat déplacé',
        'combats.appel' => 'Combat appelé', 'combats.appel_annule' => 'Appel annulé', 'combats.correction' => 'Action annulée au pupitre', 'combats.resultat' => 'Résultat confirmé',
        'combats.reouverture' => 'Résultat rouvert', 'combats.decision' => 'Décision corrigée',
        'direct.prepare' => 'Direct vidéo préparé', 'direct.arret' => 'Direct vidéo arrêté',
        'video.ajout' => 'Vidéo ajoutée', 'video.nouvel_ajout' => 'Nouvel ajout de vidéo permis',
        'video.retrait' => 'Vidéo retirée', 'video.retablissement' => 'Vidéo remise en ligne',
        'contenu.creation' => 'Contenu créé', 'contenu.modification' => 'Contenu modifié', 'contenu.fichier' => 'Fichier du contenu envoyé', 'contenu.soumission' => 'Contenu envoyé pour validation',
        'contenu.publication' => 'Contenu publié', 'contenu.renvoi' => 'Contenu renvoyé à son auteur', 'contenu.suppression' => 'Contenu supprimé',
        'passage.conditions' => 'Conditions d\'un DAN enregistrées', 'passage.fermeture' => 'DAN retiré du passage', 'passage.candidature' => 'Candidat inscrit au passage', 'passage.piece' => 'Pièce déposée au dossier',
        'passage.resultat' => 'Résultat d\'une épreuve de DAN', 'passage.publication' => 'Admis à un DAN publiés', 'passage.correction' => 'Liste des admis retirée pour correction',
        'passage.diplome' => 'Diplôme de DAN délivré', 'passage.diplome_retire' => 'Diplôme de DAN retiré', 'boutique.produit_cree' => 'Produit ajouté à la boutique', 'boutique.produit_modifie' => 'Produit de la boutique modifié',
        'boutique.video' => 'Vidéo ajoutée à un produit', 'boutique.video_supprimee' => 'Vidéo d\'un produit supprimée',
        'boutique.commande' => 'Commande passée', 'boutique.commande_payee' => 'Commande payée', 'boutique.commande_annulee' => 'Commande annulée', 'boutique.commande_etat' => 'État d\'une commande changé', 'boutique.commande_a_rembourser' => 'Commande payée deux fois, à rembourser',
        'passage.video' => 'Vidéo d\'un passage de DAN ajoutée', 'passage.video_supprimee' => 'Vidéo d\'un passage de DAN supprimée', 'athlete.grade' => 'Grade changé après un passage de DAN',
        'combats.arbitres' => 'Arbitres affectés', 'combats.arbitre' => 'Arbitre d\'un combat modifié',
        'paiement.demande' => 'Paiement demandé', 'paiement.confirmation' => 'Paiement reçu', 'paiement.echec' => 'Paiement échoué',
        'paiement.montant_different' => 'Montant reçu différent', 'annonce.envoi' => 'Annonce envoyée',
        'saison.preparation' => 'Saison préparée', 'saison.modification' => 'Saison modifiée',
        'tarifs.modification' => 'Tarifs modifiés', 'parametres.modification' => 'Paramètres modifiés',
    ];

    private const SUBJECTS = [
        'User' => [User::class, []], 'Club' => [Club::class, []], 'Athlete' => [Athlete::class, []], 'Season' => [Season::class, []],
        'Event' => [Event::class, []], 'Entry' => [Entry::class, ['athlete', 'user', 'event']],
        'Draw' => [Draw::class, ['event', 'category']], 'Licence' => [Licence::class, ['athlete', 'user']], 'Payment' => [Payment::class, []], 'Transfer' => [Transfer::class, ['athlete']], 'Announcement' => [Announcement::class, []],
        'LearningContent' => [LearningContent::class, []], 'Product' => [Product::class, []], 'Order' => [Order::class, []],
    ];

    public static function label(AuditLog $log): string
    {
        return __(self::LABELS[$log->action] ?? $log->action);
    }

    public static function type(AuditLog $log): string
    {
        return __(self::TYPES[Str::before($log->action, '.')] ?? 'Autre');
    }

    /** @return Builder<AuditLog> */
    public function search(string $term = '', string $type = '', ?int $days = null): Builder
    {
        $term = Str::squish($term);
        $actions = array_keys(array_filter(self::LABELS, fn (string $label) => $term !== '' && Str::contains(Str::ascii($label), Str::ascii($term), true) || Str::contains(__($label), $term, true)));

        return AuditLog::query()->with('actor')
            ->when(isset(self::TYPES[$type]), fn ($query) => $query->where('action', 'like', $type.'.%'))
            ->when($days, fn ($query) => $query->where('created_at', '>=', now()->subDays($days)))
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query->whereIn('action', $actions)
                ->orWhereHas('actor', function ($query) use ($term) {
                    foreach (explode(' ', $term) as $word) {
                        $query->whereAny(['last_name', 'first_name', 'email'], 'like', '%'.addcslashes($word, '%_\\').'%');
                    }
                })))
            ->latest('created_at')->latest('id');
    }

    /**
     * Actions et acteurs présents dans les lignes trouvées.
     *
     * @param  Builder<AuditLog>  $logs
     * @return Collection<int, array{label: string, hint: string}>
     */
    public function suggestions(Builder $logs, string $term): Collection
    {
        $matches = fn (string $text): bool => Str::contains(Str::ascii($text), Str::ascii($term), true) || Str::contains($text, $term, true);
        $actions = $logs->clone()->reorder()->toBase()->distinct()->pluck('action')
            ->map(fn (string $action): string => __(self::LABELS[$action] ?? ''))->filter($matches)->unique()->sort()->take(4)
            ->map(fn (string $label): array => ['label' => $label, 'hint' => __('Action')]);
        $actors = User::whereIn('id', $logs->clone()->reorder()->select('actor_id'));
        foreach (explode(' ', $term) as $word) {
            $actors->whereAny(['last_name', 'first_name', 'email'], 'like', '%'.addcslashes($word, '%_\\').'%');
        }

        return $actors->orderBy('last_name')->orderBy('first_name')->limit(4)->get()->toBase()
            ->map(fn (User $user): array => ['label' => $user->full_name, 'hint' => __('Acteur')])->concat($actions);
    }

    /**
     * Nom de l'objet de chaque ligne, avec une requête par type d'objet.
     *
     * @param  Collection<int, AuditLog>  $logs
     * @return array<string, string> identifiant de la ligne => nom
     */
    public function subjects(Collection $logs): array
    {
        $names = [];

        foreach ($logs->whereNotNull('subject_id')->groupBy('subject_type') as $type => $group) {
            [$model, $relations] = self::SUBJECTS[$type] ?? [null, []];
            $found = $model ? $model::with($relations)->findMany($group->pluck('subject_id')->unique())->keyBy('id') : collect();
            foreach ($group as $log) {
                $names[$log->id] = ($subject = $found->get($log->subject_id)) ? $this->name($subject) : '';
            }
        }

        return $names;
    }

    private function name(object $subject): string
    {
        return match (true) {
            $subject instanceof User, $subject instanceof Athlete => $subject->full_name,
            $subject instanceof Transfer => $subject->athlete->full_name,
            $subject instanceof Licence => trim($subject->holder_name.' · '.$subject->number, ' ·'),
            $subject instanceof Payment => number_format($subject->amount, 0, ',', ' ').' FCFA · '.$subject->operator->label(),
            $subject instanceof Entry => $subject->person_name.' · '.$subject->event->title,
            $subject instanceof Draw => $subject->category->label.' · '.$subject->event->title,
            $subject instanceof Event => $subject->title,
            $subject instanceof Announcement, $subject instanceof LearningContent => $subject->title,
            $subject instanceof Order => $subject->number,
            default => $subject->name,
        };
    }
}
