<?php

namespace App\Modules\Crm;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Users\User;

/**
 * Permissions of the CRM module and their default matrix, registered into
 * the Core catalogue by CrmServiceProvider, one theme of the « Rôles et
 * droits » screen per domain.
 *
 * Each domain (fiches, opportunités, devis, actions) has its own view /
 * update / delete rights; creating is part of « update ». The domain rights
 * and the revenue view carry a scope (own / das / all, AccessScope).
 */
final class Permissions
{
    /** Entreprises, personnes, rattachements, notes, pièces jointes, doublons, consentements. */
    public const FICHES_VIEW = 'crm.fiches.view';

    public const FICHES_UPDATE = 'crm.fiches.update';

    public const FICHES_DELETE = 'crm.fiches.delete';

    /** Opportunités, kanban, étapes, formations d'une opportunité. */
    public const OPPORTUNITIES_VIEW = 'crm.opportunities.view';

    public const OPPORTUNITIES_UPDATE = 'crm.opportunities.update';

    public const OPPORTUNITIES_DELETE = 'crm.opportunities.delete';

    /** Devis et lignes, PDF, copie signée, envoi, réponse du client. */
    public const QUOTES_VIEW = 'crm.quotes.view';

    public const QUOTES_UPDATE = 'crm.quotes.update';

    public const QUOTES_DELETE = 'crm.quotes.delete';

    /** Actions, « À faire », planning, compte rendu de RDV, agenda. */
    public const ACTIVITIES_VIEW = 'crm.activities.view';

    public const ACTIVITIES_UPDATE = 'crm.activities.update';

    public const ACTIVITIES_DELETE = 'crm.activities.delete';

    /** « À faire » and planning of the whole team. */
    public const ACTIVITIES_TEAM = 'crm.activities.team';

    public const REVENUE_VIEW = 'crm.revenue.view';

    /** Revenue targets. */
    public const REVENUE_MANAGE = 'crm.revenue.manage';

    /** « Tableaux de bord » (lot 1e): the page and its exports; each card follows the right of its domain. */
    /** CRM › Partenaires: offers, sales and their margins (scoped). */
    public const PARTNERS_VIEW = 'crm.partners.view';

    /** Sales and their actual share (scoped); the offers need the « Tout » scope. */
    public const PARTNERS_MANAGE = 'crm.partners.manage';

    /** Delete a partner offer even when sales use it (they go with it), with a reason. */
    public const PARTNERS_DELETE = 'crm.partners.delete';

    public const DASHBOARDS_VIEW = 'crm.dashboards.view';

    public const MERGE = 'crm.merge';

    public const IMPORT = 'crm.import';

    public const EXPORT = 'crm.export';

    public const GDPR = 'crm.gdpr';

    /** Gate (not a permission): at least one « Consulter » right, see anyView(). */
    public const ANY_VIEW = 'crm.any-view';

    /**
     * Themes of the « Rôles et droits » screen, in order: theme => permissions.
     *
     * @var array<string, list<string>>
     */
    /** Administration › Réglages du CRM (follow-up delays, dashboards). */
    public const SETTINGS = 'crm.settings';

    /** Theme registered after the Catalogue's (see CrmServiceProvider). */
    public const DATA_GROUP = 'Imports, exports';

    /** Theme of the GDPR right, shown in the « Qualité » module, registered after « Imports, exports ». */
    public const GDPR_GROUP = 'RGPD';

    public const GROUPS = [
        'Entreprises et personnes' => [self::FICHES_VIEW, self::FICHES_UPDATE, self::FICHES_DELETE, self::MERGE],
        'Opportunités' => [self::OPPORTUNITIES_VIEW, self::OPPORTUNITIES_UPDATE, self::OPPORTUNITIES_DELETE],
        'Devis' => [self::QUOTES_VIEW, self::QUOTES_UPDATE, self::QUOTES_DELETE],
        'Actions et agenda' => [self::ACTIVITIES_VIEW, self::ACTIVITIES_UPDATE, self::ACTIVITIES_DELETE, self::ACTIVITIES_TEAM],
        "Chiffre d'affaires" => [self::REVENUE_VIEW, self::REVENUE_MANAGE],
        'Partenaires' => [self::PARTNERS_VIEW, self::PARTNERS_MANAGE, self::PARTNERS_DELETE],
        'Tableaux de bord' => [self::DASHBOARDS_VIEW],
        self::DATA_GROUP => [self::IMPORT, self::EXPORT],
        self::GDPR_GROUP => [self::GDPR],
        'Réglages du CRM' => [self::SETTINGS],
    ];

    /**
     * @return array<string, array{0: string, 1: string}> permission => [French label, explanation]
     */
    public static function labels(): array
    {
        return [
            self::FICHES_VIEW => ['Consulter les entreprises et personnes', 'Voir les fiches entreprises et personnes, leurs rattachements, notes et pièces jointes.'],
            self::FICHES_UPDATE => ['Créer et modifier les entreprises et personnes', 'Créer et modifier les fiches, leurs rattachements, notes, pièces jointes et consentements.'],
            self::FICHES_DELETE => ['Supprimer des entreprises et personnes', 'Mettre des fiches à la corbeille, les restaurer et consulter la corbeille.'],
            self::MERGE => ['Fusionner les doublons', 'Fusionner deux fiches en double (définitif).'],
            self::OPPORTUNITIES_VIEW => ['Consulter les opportunités', 'Voir les opportunités, le pipeline et leurs changements d\'étape.'],
            self::OPPORTUNITIES_UPDATE => ['Créer et modifier les opportunités', 'Créer et modifier les opportunités, changer leur étape et leurs formations.'],
            self::OPPORTUNITIES_DELETE => ['Supprimer des opportunités', 'Mettre des opportunités à la corbeille, et consulter celles des fiches à la corbeille.'],
            self::QUOTES_VIEW => ['Consulter les devis', 'Voir les devis, leur PDF et leur copie signée.'],
            self::QUOTES_UPDATE => ['Créer et modifier les devis', 'Créer, modifier et dupliquer les devis, les envoyer et enregistrer la réponse du client.'],
            self::QUOTES_DELETE => ['Supprimer des devis', 'Mettre des devis brouillons à la corbeille, et consulter ceux des fiches à la corbeille.'],
            self::ACTIVITIES_VIEW => ['Consulter les actions', 'Voir les actions, « À faire », le planning et l\'agenda.'],
            self::ACTIVITIES_UPDATE => ['Créer et modifier les actions', 'Créer, modifier, reporter et terminer des actions, saisir un compte rendu de RDV.'],
            self::ACTIVITIES_DELETE => ['Supprimer des actions', 'Supprimer des actions.'],
            self::ACTIVITIES_TEAM => ['Voir les actions de l\'équipe', 'Afficher « À faire » et le planning de toute l\'équipe.'],
            self::REVENUE_VIEW => ['Consulter le chiffre d\'affaires', 'Voir le chiffre d\'affaires signé par DAS.'],
            self::REVENUE_MANAGE => ['Gérer les objectifs de chiffre d\'affaires', 'Fixer les objectifs de chiffre d\'affaires de chaque DAS.'],
            self::PARTNERS_VIEW => ['Consulter les partenaires', 'Voir les formations partenaires, les mouvements avec les sous-traitants et revendeurs, leurs marges et le rapport.'],
            self::PARTNERS_MANAGE => ['Gérer les partenaires', 'Saisir les mouvements et leur réel ; avec le périmètre « Tout », gérer les formations partenaires.'],
            self::PARTNERS_DELETE => ['Supprimer les formations partenaires', 'Supprimer une formation partenaire même utilisée par des mouvements, qui sont supprimés avec elle, en donnant une justification (avec « Gérer les partenaires » sur « Tout »).'],
            self::DASHBOARDS_VIEW => ['Consulter les tableaux de bord', 'Voir les tableaux de bord commerciaux et les exporter (avec « Exporter vers Excel ») ; chaque indicateur suit le droit de son domaine.'],
            self::IMPORT => ['Importer des fichiers', 'Importer des fichiers CSV ou Excel et annuler un import.'],
            self::EXPORT => ['Exporter vers Excel', 'Télécharger les listes filtrées au format Excel.'],
            self::SETTINGS => ['Régler le CRM', 'Délais de relance et réglages des tableaux de bord commerciaux.'],
            self::GDPR => ['Gérer le RGPD', "Exporter les données d'une personne, l'anonymiser, gérer les durées de conservation."],
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    /**
     * The four « Consulter » rights: holding one opens the CRM (menu,
     * global search, « Accueil »).
     *
     * @return list<string>
     */
    public static function views(): array
    {
        return [self::FICHES_VIEW, self::OPPORTUNITIES_VIEW, self::QUOTES_VIEW, self::ACTIVITIES_VIEW];
    }

    /**
     * The domain rights (view / update / delete of the four domains).
     *
     * @return list<string>
     */
    public static function domains(): array
    {
        return [
            self::FICHES_VIEW, self::FICHES_UPDATE, self::FICHES_DELETE,
            self::OPPORTUNITIES_VIEW, self::OPPORTUNITIES_UPDATE, self::OPPORTUNITIES_DELETE,
            self::QUOTES_VIEW, self::QUOTES_UPDATE, self::QUOTES_DELETE,
            self::ACTIVITIES_VIEW, self::ACTIVITIES_UPDATE, self::ACTIVITIES_DELETE,
        ];
    }

    /**
     * Permissions carrying a scope (own / das / all).
     *
     * @return list<string>
     */
    public static function scoped(): array
    {
        return [...self::domains(), self::REVENUE_VIEW, self::PARTNERS_VIEW, self::PARTNERS_MANAGE];
    }

    /**
     * At least one « Consulter » right of a domain.
     */
    public static function anyView(User $user): bool
    {
        foreach (self::views() as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public static function defaultsFor(Role $role): array
    {
        $views = self::views();
        $updates = [self::FICHES_UPDATE, self::OPPORTUNITIES_UPDATE, self::QUOTES_UPDATE, self::ACTIVITIES_UPDATE];

        return match ($role) {
            Role::AdminOrganisme => self::all(),
            Role::Direction => [...$views, self::ACTIVITIES_TEAM, self::REVENUE_VIEW, self::REVENUE_MANAGE, self::PARTNERS_VIEW, self::PARTNERS_MANAGE, self::EXPORT, self::GDPR, self::DASHBOARDS_VIEW],
            Role::ChargeRelations => [...self::domains(), self::MERGE, self::REVENUE_VIEW, self::PARTNERS_VIEW, self::PARTNERS_MANAGE, self::IMPORT, self::EXPORT, self::DASHBOARDS_VIEW],
            // Removing an action was part of « Modifier » before 0.5.0.
            Role::Assistant => [...$views, ...$updates, self::ACTIVITIES_DELETE, self::DASHBOARDS_VIEW],
            Role::ResponsableDas => [...$views, self::REVENUE_VIEW, self::PARTNERS_VIEW, self::EXPORT, self::DASHBOARDS_VIEW],
            // A trainer reaches his séances, and his own actions (the follow-up calls, lot 1e): never the fiches.
            // « Admin (bureau) »: the direction's defaults (Permissions::defaultsFor).
            Role::Commercial => [],
            Role::Formateur => [self::ACTIVITIES_VIEW, self::ACTIVITIES_UPDATE],
        };
    }

    /**
     * Default scope of the scoped permissions (missing: the whole organisme).
     * The Responsable DAS works in the DAS he follows, whatever he is granted.
     *
     * @return array<string, AccessScope>
     */
    public static function defaultScopesFor(Role $role): array
    {
        return match ($role) {
            Role::ChargeRelations => [self::REVENUE_VIEW => AccessScope::Own, self::PARTNERS_VIEW => AccessScope::Own, self::PARTNERS_MANAGE => AccessScope::Own],
            Role::ResponsableDas => array_fill_keys(self::scoped(), AccessScope::Das),
            Role::Formateur => [self::ACTIVITIES_VIEW => AccessScope::Own, self::ACTIVITIES_UPDATE => AccessScope::Own],
            default => [],
        };
    }

    /**
     * Prerequisite of each dependent right (the « Rôles et droits » screen
     * grants it along and revokes the dependents with it).
     *
     * @return array<string, string>
     */
    public static function requires(): array
    {
        return [
            'crm.fiches.update' => 'crm.fiches.view',
            'crm.fiches.delete' => 'crm.fiches.view',
            'crm.merge' => 'crm.fiches.view',
            'crm.opportunities.update' => 'crm.opportunities.view',
            'crm.opportunities.delete' => 'crm.opportunities.view',
            'crm.quotes.update' => 'crm.quotes.view',
            'crm.quotes.delete' => 'crm.quotes.view',
            'crm.activities.update' => 'crm.activities.view',
            'crm.activities.delete' => 'crm.activities.view',
            'crm.activities.team' => 'crm.activities.view',
            'crm.revenue.manage' => 'crm.revenue.view',
            'crm.partners.manage' => 'crm.partners.view',
            'crm.partners.delete' => 'crm.partners.manage',
        ];
    }
}
