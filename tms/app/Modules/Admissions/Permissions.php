<?php

namespace App\Modules\Admissions;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;

/**
 * Permissions of the Admissions module and their default matrix, registered
 * into the Core catalogue by AdmissionsServiceProvider. Creating is part of
 * « update »; the candidature rights carry a scope (own: responsible or
 * creator; das: the DAS of the candidature). The sensitive data (RQTH,
 * adaptation needs, interview report) need their own right, organisme-wide.
 */
final class Permissions
{
    public const CANDIDATURES_VIEW = 'admissions.candidatures.view';

    public const CANDIDATURES_UPDATE = 'admissions.candidatures.update';

    public const CANDIDATURES_DELETE = 'admissions.candidatures.delete';

    /** The NIR (social security number): Région form, « Votre situation », person form. */
    public const SENSITIVE_VIEW = 'admissions.sensitive.view';

    public const RQTH_VIEW = 'admissions.rqth.view';

    public const ADAPTATION_VIEW = 'admissions.adaptation.view';

    public const INTERVIEW_REPORT_VIEW = 'admissions.interview_report.view';

    /** Validate or discard what the external API received (scoped by the training's DAS). */
    public const API_RECEPTIONS_REVIEW = 'admissions.api_receptions.review';

    /** See the information meetings, their dashboard, registrations and received records. */
    public const INFO_MEETINGS_VIEW = 'admissions.info_meetings.view';

    /** Create and edit a meeting, register or add a person, invite, convene, remind, open the public link. */
    public const INFO_MEETINGS_MANAGE = 'admissions.info_meetings.manage';

    /** Validate, correct or discard the records filled in by the candidates. */
    public const INFO_MEETINGS_VALIDATE = 'admissions.info_meetings.validate';

    /** Read an identity document with a phone at the meeting (no scope: the meeting is reached by its binding). */
    /** Switch the information meetings on or off for a DAS (scope: which DAS). */
    public const INFO_MEETINGS_ACTIVATE = 'admissions.info_meetings.activate';

    public const ID_SCAN = 'admissions.id_scan';

    /** Send the positioning test and grade the online tests. */
    public const POSITIONING_MANAGE = 'admissions.positioning.manage';

    /** Administration › Livret d'apprentissage. */
    public const SETTINGS = 'admissions.settings';

    /**
     * Themes of the « Rôles et droits » screen, in order: theme => permissions.
     *
     * @var array<string, list<string>>
     */
    public const GROUPS = [
        'Candidats' => [self::CANDIDATURES_VIEW, self::CANDIDATURES_UPDATE, self::CANDIDATURES_DELETE, self::POSITIONING_MANAGE, self::API_RECEPTIONS_REVIEW],
        'Infos collectives' => [self::INFO_MEETINGS_VIEW, self::INFO_MEETINGS_ACTIVATE, self::INFO_MEETINGS_MANAGE, self::INFO_MEETINGS_VALIDATE, self::ID_SCAN],
        'Données sensibles des candidats' => [self::RQTH_VIEW, self::ADAPTATION_VIEW, self::INTERVIEW_REPORT_VIEW, self::SENSITIVE_VIEW],
        'Réglages des formations' => [self::SETTINGS],
    ];

    /**
     * @return array<string, array{0: string, 1: string}> permission => [French label, explanation]
     */
    public static function labels(): array
    {
        return [
            self::CANDIDATURES_VIEW => ['Consulter les candidatures', 'Voir les candidats, apprenants et alternants, leur parcours d\'admission et leur contrat.'],
            self::CANDIDATURES_UPDATE => ['Créer et modifier les candidatures', "Ouvrir une candidature, la modifier, changer l'étape, ses fichiers, le contrat d'alternance, les dispenses et créer le dossier."],
            self::POSITIONING_MANAGE => ['Envoyer et corriger les tests de positionnement', "Envoyer le lien du test à un candidat ou à tous les présents d'une info collective, et noter les tests en ligne."],
            self::API_RECEPTIONS_REVIEW => ["Valider les candidatures reçues par l'API", 'Vérifier les candidatures et listes de stagiaires envoyées par le site web ou un commanditaire : la validation crée ou complète la personne et sa candidature.'],
            self::INFO_MEETINGS_VIEW => ['Consulter les infos collectives', 'Voir les infos collectives, leur tableau de bord, leurs inscrits et les fiches reçues.'],
            self::INFO_MEETINGS_ACTIVATE => ['Activer les infos collectives', 'Allumer ou éteindre les infos collectives d\'un DAS : un DAS éteint n\'accepte plus de nouvelle info collective.'],
            self::INFO_MEETINGS_MANAGE => ['Organiser les infos collectives et inscrire', 'Créer et modifier une info collective, inscrire ou ajouter une personne, déplacer, envoyer convocations, invitations et relances, ouvrir le lien public.'],
            self::INFO_MEETINGS_VALIDATE => ['Valider les fiches reçues', 'Valider, corriger ou écarter les fiches remplies par les candidats ; la validation crée ou complète la personne et sa candidature.'],
            self::ID_SCAN => ["Scanner les pièces d'identité", "Lire une pièce d'identité avec un téléphone pour remplir la fiche d'une personne à l'info collective."],
            self::CANDIDATURES_DELETE => ['Supprimer des candidatures', 'Mettre des candidatures à la corbeille et les restaurer.'],
            self::SETTINGS => ['Régler les modèles de livret', 'Textes, annexes et signataires des livrets, des alternants comme des autres stagiaires.'],
            self::RQTH_VIEW => ['Voir et saisir la RQTH', 'Reconnaissance de travailleur handicapé : fiche candidat, fiche Région (BOE) et Cerfa.'],
            self::ADAPTATION_VIEW => ["Voir et saisir les besoins d'adaptation", "Besoins d'adaptation notés sur la fiche candidat."],
            self::INTERVIEW_REPORT_VIEW => ["Voir le compte rendu d'entretien", "Lire et saisir le compte rendu d'entretien et ouvrir son PDF, qui reprend la RQTH et les besoins d'adaptation."],
            self::SENSITIVE_VIEW => ['Voir le numéro de sécurité sociale (NIR)', 'Voir et saisir le NIR : fiche Région, « Votre situation » des infos collectives et fiche de la personne.'],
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
     * @return list<string>
     */
    public static function scoped(): array
    {
        return [...self::GROUPS['Candidats'], self::INFO_MEETINGS_VIEW, self::INFO_MEETINGS_ACTIVATE, self::INFO_MEETINGS_MANAGE, self::INFO_MEETINGS_VALIDATE];
    }

    /**
     * @return list<string>
     */
    public static function defaultsFor(Role $role): array
    {
        $work = [self::CANDIDATURES_VIEW, self::CANDIDATURES_UPDATE, self::API_RECEPTIONS_REVIEW, self::INFO_MEETINGS_VIEW, self::INFO_MEETINGS_MANAGE, self::INFO_MEETINGS_VALIDATE, self::ID_SCAN, self::POSITIONING_MANAGE];

        return match ($role) {
            Role::AdminOrganisme => self::all(),
            Role::Direction => [self::CANDIDATURES_VIEW, self::SENSITIVE_VIEW, self::RQTH_VIEW, self::ADAPTATION_VIEW, self::INTERVIEW_REPORT_VIEW, self::INFO_MEETINGS_VIEW, self::INFO_MEETINGS_ACTIVATE],
            Role::ResponsableDas => [...$work, self::INFO_MEETINGS_ACTIVATE],
            Role::ChargeRelations, Role::Assistant => $work,
            // « Admin (bureau) »: the direction's defaults (Permissions::defaultsFor).
            Role::Commercial => [],
            Role::Formateur => [],
        };
    }

    /**
     * @return array<string, AccessScope>
     */
    public static function defaultScopesFor(Role $role): array
    {
        return match ($role) {
            Role::ResponsableDas => array_fill_keys(self::scoped(), AccessScope::Das),
            default => [],
        };
    }

    /**
     * Ordinary scopes never offered for a right: switching a DAS on or off,
     * « Ses fiches » means nothing there.
     *
     * @return array<string, list<AccessScope>>
     */
    public static function withoutScopes(): array
    {
        return [self::INFO_MEETINGS_ACTIVATE => [AccessScope::Own]];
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
            'admissions.candidatures.update' => 'admissions.candidatures.view',
            'admissions.candidatures.delete' => 'admissions.candidatures.view',
            'admissions.sensitive.view' => 'admissions.candidatures.view',
            'admissions.rqth.view' => 'admissions.candidatures.view',
            'admissions.adaptation.view' => 'admissions.candidatures.view',
            'admissions.interview_report.view' => 'admissions.candidatures.view',
            'admissions.positioning.manage' => 'admissions.candidatures.view',
            'admissions.api_receptions.review' => 'admissions.candidatures.update',
            'admissions.info_meetings.activate' => 'admissions.info_meetings.view',
            'admissions.info_meetings.manage' => 'admissions.info_meetings.view',
            'admissions.info_meetings.validate' => 'admissions.info_meetings.view',
            'admissions.id_scan' => 'admissions.info_meetings.view',
        ];
    }
}
