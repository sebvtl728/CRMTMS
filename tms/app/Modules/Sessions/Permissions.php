<?php

namespace App\Modules\Sessions;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;

/**
 * Permissions of the Sessions module (lot 2a, planning 0.8.0) and their
 * default matrix, registered into the Core catalogue by
 * SessionsServiceProvider, one theme of the « Rôles et droits » screen per
 * domain. Creating is part of « update »; the rights on dossiers, sessions,
 * séances and attendance carry a scope (own / das / all, AccessScope), the
 * séances, their attendance and the follow-up booklets also « Ses séances »
 * (trainer: those of the trainer linked to the user); trainers carry own / das / all too (own: created
 * by or linked to the user; das: attached to a DAS he follows or to none);
 * rooms are organisme-wide.
 */
final class Permissions
{
    /** Dossiers : contractant, lignes, financements, prix. */
    public const DOSSIERS_VIEW = 'sessions.dossiers.view';

    public const DOSSIERS_UPDATE = 'sessions.dossiers.update';

    public const DOSSIERS_DELETE = 'sessions.dossiers.delete';

    /** Sessions de formation et inscriptions des stagiaires. */
    public const SESSIONS_VIEW = 'sessions.sessions.view';

    public const SESSIONS_UPDATE = 'sessions.sessions.update';

    public const SESSIONS_DELETE = 'sessions.sessions.delete';

    /** The archive of a finished session: its pieces checked, then in a ZIP. Each family of pieces keeps its own right. */
    public const ARCHIVE_EXPORT = 'sessions.archive.export';

    /** Séances of the sessions (planning) and the attendance taken there (0.8.0). */
    public const SEANCES_VIEW = 'sessions.seances.view';

    public const SEANCES_MANAGE = 'sessions.seances.manage';

    public const ATTENDANCE_MANAGE = 'sessions.attendance.manage';

    public const ATTENDANCE_CLOSE = 'sessions.attendance.close';

    /** From the online signing, bring forward the entry day of a trainee expected later (2026-11-21). */
    public const ATTENDANCE_ADVANCE_ENTRY = 'sessions.attendance.advance_entry';

    /** Trainers (CRM people declared trainers) and their unavailabilities. */
    public const TRAINERS_MANAGE = 'sessions.trainers.manage';

    /** Approve or refuse the unavailabilities a trainer enters in « Mon planning » (2026-12-10). */
    public const UNAVAILABILITIES_VALIDATE = 'sessions.trainers.validate_unavailabilities';

    /** Approve or refuse the freelance trainers added by whoever lacks this right (2026-12-10). */
    public const TRAINERS_APPROVE = 'sessions.trainers.approve';

    /** Rooms and closure periods of the organisme (« Réglages » of the sessions). */
    public const ROOMS_MANAGE = 'sessions.rooms.manage';

    /** Follow-up booklets of the trainees: centre pages, visa, grid (spec 2026-11-30). */
    public const BOOKLETS_MANAGE = 'sessions.booklets.manage';

    /** Administration › Règle d'abandon et suivi. */
    public const SETTINGS = 'sessions.settings';

    /**
     * Themes of the « Rôles et droits » screen, in order: theme => permissions.
     *
     * @var array<string, list<string>>
     */
    public const GROUPS = [
        'Dossiers' => [self::DOSSIERS_VIEW, self::DOSSIERS_UPDATE, self::DOSSIERS_DELETE],
        'Sessions et inscriptions' => [self::SESSIONS_VIEW, self::SESSIONS_UPDATE, self::SESSIONS_DELETE, self::ARCHIVE_EXPORT],
        'Planning et présences' => [self::SEANCES_VIEW, self::SEANCES_MANAGE, self::ATTENDANCE_MANAGE, self::ATTENDANCE_CLOSE, self::ATTENDANCE_ADVANCE_ENTRY],
        'Formateurs et salles' => [self::TRAINERS_MANAGE, self::TRAINERS_APPROVE, self::UNAVAILABILITIES_VALIDATE, self::ROOMS_MANAGE],
        'Livrets' => [self::BOOKLETS_MANAGE],
        'Réglages des formations' => [self::SETTINGS],
    ];

    /** Rights that may also carry « Ses séances » (AccessScope::Trainer). */
    public const TRAINER_SCOPED = [self::SEANCES_VIEW, self::ATTENDANCE_MANAGE, self::BOOKLETS_MANAGE];

    /**
     * @return array<string, array{0: string, 1: string}> permission => [French label, explanation]
     */
    public static function labels(): array
    {
        return [
            self::DOSSIERS_VIEW => ['Consulter les dossiers', 'Voir les dossiers de formation, leurs lignes, leur prix et leurs financements.'],
            self::DOSSIERS_UPDATE => ['Créer et modifier les dossiers', 'Créer un dossier (depuis un devis accepté ou à la main), modifier ses lignes et ses financements, changer son état.'],
            self::DOSSIERS_DELETE => ['Supprimer des dossiers', 'Mettre des dossiers à la corbeille et les restaurer.'],
            self::SESSIONS_VIEW => ['Consulter les sessions', 'Voir les sessions de formation, leur calendrier et leurs inscrits.'],
            self::SESSIONS_UPDATE => ['Créer et modifier les sessions et inscriptions', 'Planifier et modifier les sessions, inscrire et désinscrire des stagiaires, enregistrer un abandon.'],
            self::SESSIONS_DELETE => ['Supprimer des sessions', 'Mettre des sessions à la corbeille et les restaurer.'],
            self::ARCHIVE_EXPORT => ['Exporter l\'archive d\'une session', 'Contrôler les pièces d\'une session terminée et les télécharger dans un seul fichier. Ne donne accès à rien de plus : une pièce que l\'utilisateur ne peut pas voir reste absente.'],
            self::SEANCES_VIEW => ['Consulter les séances', 'Voir le planning des séances, leurs formateurs et leurs salles. « Ses séances » : celles dont il est le formateur, et leurs sessions.'],
            self::SEANCES_MANAGE => ['Planifier les séances', 'Créer, déplacer, annuler et supprimer des séances, générer les séances d\'un module.'],
            self::ATTENDANCE_MANAGE => ['Saisir les présences', 'Noter les présences des séances et les heures réalisées par mois. « Ses séances » : celles dont il est le formateur.'],
            self::ATTENDANCE_CLOSE => ['Clôturer les présences', 'Clôturer un mois de présences d\'une session et le rouvrir (avec un motif).'],
            self::ATTENDANCE_ADVANCE_ENTRY => ['Faire entrer un stagiaire en formation', 'Depuis l\'émargement en ligne, avancer la date d\'entrée d\'un stagiaire inscrit au jour de la demi-journée, pour qu\'il puisse signer.'],
            self::TRAINERS_MANAGE => ['Gérer les formateurs', 'Déclarer des formateurs, leur statut, leurs DAS, leurs indisponibilités et leur compte. Un formateur sans DAS reste visible de tous.'],
            self::UNAVAILABILITIES_VALIDATE => ['Valider les indisponibilités des formateurs', 'Valider ou refuser les indisponibilités qu\'un formateur saisit dans « Mon planning » ; seules les validées comptent dans les alertes du planning. « Ses DAS » : les formateurs rattachés à un de ses DAS. Jamais les siennes.'],
            self::TRAINERS_APPROVE => ['Valider les formateurs externes', 'Recevoir les demandes de validation des formateurs indépendants ajoutés par quelqu\'un qui n\'a pas ce droit, et les valider ou les refuser (Administration › Formateurs à valider). Un formateur en attente ne peut pas être affecté à une séance ; un indépendant ajouté par un détenteur de ce droit est validé d\'office.'],
            self::BOOKLETS_MANAGE => ['Suivre les livrets', 'Saisir les observations du centre, la grille de compétences et les visites, viser les pages du mois des livrets de suivi (centre, entreprise, stage) et envoyer les liens de suivi à l\'apprenti, au stagiaire et au tuteur. « Ses fiches » : les dossiers dont il est responsable ou qu\'il a créés ; « Ses DAS » : le DAS de la session ou, pour un contrat d\'alternance, celui du dossier ; « Ses séances » : les stagiaires des sessions où le formateur a des séances.'],
            self::SETTINGS => ["Régler l'abandon et le suivi", 'Fixer la règle d\'abandon des stagiaires et le suivi après la formation.'],
            self::ROOMS_MANAGE => ['Gérer les salles et fermetures', 'Paramétrer les salles de formation et les périodes de fermeture de l\'organisme.'],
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
     * The rights of the module that carry a scope: all but rooms and settings.
     *
     * @return list<string>
     */
    public static function scoped(): array
    {
        return array_values(array_diff(self::all(), [self::ROOMS_MANAGE, self::SETTINGS]));
    }

    /**
     * Scopes offered on top of own / das / all: « Ses séances ».
     *
     * @return array<string, list<AccessScope>>
     */
    public static function extraScopes(): array
    {
        return array_fill_keys(self::TRAINER_SCOPED, [AccessScope::Trainer]);
    }

    /**
     * @return list<string>
     */
    public static function defaultsFor(Role $role): array
    {
        $views = [self::DOSSIERS_VIEW, self::SESSIONS_VIEW];
        $planning = [self::SEANCES_VIEW, self::SEANCES_MANAGE, self::ATTENDANCE_MANAGE, self::ATTENDANCE_CLOSE, self::TRAINERS_MANAGE, self::ROOMS_MANAGE];

        return match ($role) {
            Role::AdminOrganisme => self::all(),
            Role::Direction => [...$views, self::ARCHIVE_EXPORT, ...$planning, self::ATTENDANCE_ADVANCE_ENTRY, self::UNAVAILABILITIES_VALIDATE],
            // He sees the sessions of his DAS: their séances too, and manages the trainers of his DAS. He manages their
            // attendance (validating a half-day, confirming a catch-up: his « À traiter » alerts, 2026-12-01), never closes a month.
            Role::ResponsableDas => [...$views, self::ARCHIVE_EXPORT, self::SEANCES_VIEW, self::TRAINERS_MANAGE, self::UNAVAILABILITIES_VALIDATE, self::ATTENDANCE_MANAGE, self::ATTENDANCE_ADVANCE_ENTRY, self::BOOKLETS_MANAGE],
            // Who manages the sessions plans them (closing a month: direction and administrator).
            // The follow-up booklets (charge de relations, assistant, Responsable DAS, trainer), as the former apprenticeship booklet right.
            Role::ChargeRelations, Role::Assistant => [
                ...$views, self::DOSSIERS_UPDATE, self::SESSIONS_UPDATE, ...array_values(array_diff($planning, [self::ATTENDANCE_CLOSE])), self::BOOKLETS_MANAGE,
                // The assistant prepares the audits.
                ...($role === Role::Assistant ? [self::ARCHIVE_EXPORT] : []),
            ],
            // « Admin (bureau) »: the direction's defaults (Permissions::defaultsFor).
            Role::Commercial => [],
            Role::Formateur => self::TRAINER_SCOPED,
        };
    }

    /**
     * Default scope of the scoped permissions (missing: the whole organisme).
     * The Responsable DAS works in the DAS he follows, the Formateur on his
     * own séances.
     *
     * @return array<string, AccessScope>
     */
    public static function defaultScopesFor(Role $role): array
    {
        return match ($role) {
            Role::ResponsableDas => array_fill_keys(self::scoped(), AccessScope::Das),
            Role::Formateur => array_fill_keys(self::TRAINER_SCOPED, AccessScope::Trainer),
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
            'sessions.dossiers.update' => 'sessions.dossiers.view',
            'sessions.dossiers.delete' => 'sessions.dossiers.view',
            'sessions.sessions.update' => 'sessions.sessions.view',
            'sessions.sessions.delete' => 'sessions.sessions.view',
            'sessions.archive.export' => 'sessions.sessions.view',
            'sessions.seances.manage' => 'sessions.seances.view',
            'sessions.attendance.manage' => 'sessions.seances.view',
            'sessions.attendance.close' => 'sessions.seances.view',
            'sessions.attendance.advance_entry' => 'sessions.seances.view',
        ];
    }
}
