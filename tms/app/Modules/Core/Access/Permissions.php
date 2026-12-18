<?php

namespace App\Modules\Core\Access;

/**
 * Permission catalogue: Core's administration permissions plus those the
 * modules register (Permissions::registerModule, e.g. crm.* from
 * CrmServiceProvider).
 */
final class Permissions
{
    public const USERS_MANAGE = 'users.manage';

    public const COMPANIES_MANAGE = 'companies.manage';

    public const REFERENCES_MANAGE = 'references.manage';

    public const CONNECTORS_MANAGE = 'connectors.manage';

    public const AUDIT_VIEW = 'audit.view';

    /** Administration › Sécurité. */
    public const SETTINGS_SECURITY = 'settings.security';

    /** Administration › Modèles d'e-mails. */
    public const SETTINGS_MAIL_TEMPLATES = 'settings.mail_templates';

    /** Administration › Modèles de documents. */
    public const SETTINGS_DOCUMENT_TEXTS = 'settings.document_texts';

    /** Administration › Automatismes. */
    public const SETTINGS_AUTOMATION = 'settings.automation';

    /** Administration › Champs personnalisés. */
    public const SETTINGS_CUSTOM_FIELDS = 'settings.custom_fields';

    /** Durée de conservation RGPD (page RGPD du CRM). */
    public const SETTINGS_GDPR = 'settings.gdpr';

    /** Administration › Bac à sable. */
    public const SETTINGS_SANDBOX = 'settings.sandbox';

    public const EXPORTS_RUN = 'exports.run';

    /** Administration › Corbeille: see everything trashed in the organisme and restore it (no scope). */
    public const TRASH_MANAGE = 'trash.manage';

    /** Administration › Sauvegardes: backup now, NAS copy, full export (self-hosted install only). */
    public const BACKUPS_MANAGE = 'backups.manage';

    /** « Rôles et droits » screen: the administrator only, never editable. */
    public const ROLES_MANAGE = 'roles.manage';

    /**
     * Never granted to another role from the « Rôles et droits » screen
     * (the administrator always holds them): whoever manages users or rights
     * could otherwise give himself everything, and whoever manages the
     * connectors could point the organisme's SMTP at his own relay and
     * capture the next invitation link.
     */
    public const LOCKED = [self::USERS_MANAGE, self::ROLES_MANAGE, self::CONNECTORS_MANAGE];

    /** @var array<string, string> permission => warning shown on the « Rôles et droits » screen */
    public const WARNINGS = [
        self::EXPORTS_RUN => "Droit de niveau administrateur : les exports système portent sur tout l'organisme, sans tenir compte des périmètres.",
        self::SETTINGS_SECURITY => "Droit de niveau administrateur : sécurité des sessions de tout l'organisme.",
        self::SETTINGS_GDPR => 'Droit de niveau administrateur : durée de conservation des données personnelles avant anonymisation.',
        self::SETTINGS_SANDBOX => 'Droit de niveau administrateur : remet à zéro les données du bac à sable.',
        self::BACKUPS_MANAGE => "Droit de niveau administrateur : l'export complet contient toutes les données de l'organisme.",
        // Module permission named by its string: Core never depends on a module.
        'crm.import' => 'Import : seules les fiches de votre périmètre de modification sont complétées ; une fiche existante hors périmètre est ignorée.',
    ];

    /**
     * Rights worth a mandatory double authentification: the roles screen
     * warns when a role without it holds one of them.
     */
    public const TWO_FACTOR_ADVISED = [self::SETTINGS_SECURITY, self::SETTINGS_GDPR, self::SETTINGS_SANDBOX, self::AUDIT_VIEW, self::EXPORTS_RUN, self::TRASH_MANAGE, self::BACKUPS_MANAGE];

    /** Theme of the Core permissions on the « Rôles et droits » screen. */
    public const CORE_GROUP = 'Administration';

    /**
     * Groups (sub-headings of the Admin module on the « Rôles et droits »
     * screen) of the Core permissions, in screen order.
     *
     * @var array<string, list<string>>
     */
    public const CORE_GROUPS = [
        'Utilisateurs et rôles' => [self::USERS_MANAGE, self::ROLES_MANAGE],
        'Sociétés' => [self::COMPANIES_MANAGE],
        'Référentiels' => [self::REFERENCES_MANAGE],
        'Connecteurs' => [self::CONNECTORS_MANAGE],
        'Paramètres' => [self::SETTINGS_SECURITY, self::SETTINGS_MAIL_TEMPLATES, self::SETTINGS_DOCUMENT_TEXTS, self::SETTINGS_AUTOMATION, self::SETTINGS_CUSTOM_FIELDS, self::SETTINGS_GDPR, self::SETTINGS_SANDBOX],
        'Journal' => [self::AUDIT_VIEW],
        'Exports système' => [self::EXPORTS_RUN],
        'Corbeille' => [self::TRASH_MANAGE],
        'Sauvegardes' => [self::BACKUPS_MANAGE],
    ];

    /** @var array<string, array{0: string, 1: string}> permission => [French label, one-sentence explanation] */
    private const CORE_LABELS = [
        self::USERS_MANAGE => ['Gérer les utilisateurs', 'Inviter, modifier, désactiver les comptes et changer leur rôle.'],
        self::ROLES_MANAGE => ['Gérer les rôles et droits', 'Modifier les droits de chaque rôle sur cet écran.'],
        self::COMPANIES_MANAGE => ['Gérer les sociétés', 'Créer et modifier les sociétés émettrices des devis (mentions légales, logo, numérotation).'],
        self::REFERENCES_MANAGE => ['Gérer les référentiels', 'Modifier les listes paramétrables (DAS, étapes, origines…).'],
        self::CONNECTORS_MANAGE => ['Gérer les connecteurs', 'Configurer les logiciels externes (messagerie, annuaire des entreprises, agenda…).'],
        self::AUDIT_VIEW => ["Consulter le journal d'audit", "Voir qui a fait quoi et quand dans l'organisme."],
        self::SETTINGS_SECURITY => ['Gérer la sécurité', "Régler la sécurité de l'organisme (déconnexion après inactivité…)."],
        self::SETTINGS_MAIL_TEMPLATES => ["Gérer les modèles d'e-mails", "Modifier les textes des e-mails envoyés au nom de l'organisme, dont l'invitation."],
        self::SETTINGS_DOCUMENT_TEXTS => ['Gérer les modèles de documents', 'Modifier les textes des documents de formation (convention, convocation, attestation…).'],
        self::SETTINGS_AUTOMATION => ['Gérer les automatismes', 'Régler les délais des envois automatiques et les lancer à la main.'],
        self::SETTINGS_CUSTOM_FIELDS => ['Gérer les champs personnalisés', 'Ajouter et modifier les informations complémentaires des candidatures et des formations.'],
        self::SETTINGS_GDPR => ['Régler la conservation RGPD', 'Fixer la durée de conservation des données personnelles avant anonymisation.'],
        self::SETTINGS_SANDBOX => ['Gérer le bac à sable', 'Remettre à zéro les données de démonstration (installation locale seulement).'],
        self::EXPORTS_RUN => ['Lancer les exports système', "Exports techniques de l'organisme (hors exports Excel des listes)."],
        self::TRASH_MANAGE => ['Gérer la corbeille', "Voir tout ce qui a été supprimé dans l'organisme et le restaurer."],
        self::BACKUPS_MANAGE => ['Gérer les sauvegardes', 'Suivre les sauvegardes, en lancer une, brancher la copie sur le NAS et préparer un export complet des données (Administration › Sauvegardes).'],
    ];

    /**
     * Permissions of the modules (crm.*, ...), registered by their service
     * provider so that Core never depends on a module.
     *
     * @var array<string, array{permissions: list<string>, defaults: callable(Role): list<string>, labels: array<string, array{0: string, 1: string}>, group: string, scoped: list<string>, defaultScopes: (callable(Role): array<string, AccessScope>)|null, extraScopes: array<string, list<AccessScope>>, withoutScopes: array<string, list<AccessScope>>, screen: ?ScreenModule, requires: array<string, string>}>
     */
    private static array $modules = [];

    /**
     * Adds a module's permissions to the catalogue and its default matrix.
     * Call from the module's ServiceProvider::register() (gates are defined in
     * AccessServiceProvider::boot()). Registering a module again replaces it.
     *
     * Every permission comes with its French label and explanation (the
     * « Rôles et droits » screen; a test fails for one without), under $group.
     *
     * @param  list<string>  $permissions
     * @param  callable(Role): list<string>  $defaultsFor
     * @param  array<string, array{0: string, 1: string}>  $labels  permission => [label, explanation]
     * @param  list<string>  $scoped  permissions that carry a scope (own / das / all)
     * @param  (callable(Role): array<string, AccessScope>)|null  $defaultScopesFor  default scope of the scoped permissions, per role (all when missing)
     * @param  array<string, list<AccessScope>>  $extraScopes  scoped permission => scopes offered on top of own / das / all (AccessScope::Trainer)
     * @param  array<string, list<AccessScope>>  $withoutScopes  scoped permission => ordinary scopes never offered for it (« Ses fiches » on a right about DAS)
     * @param  ScreenModule|null  $screen  module of the « Rôles et droits » screen and of the sidebar
     * @param  array<string, string>  $requires  dependent permission => its prerequisite (« Consulter … »), filtered to $permissions
     */
    public static function registerModule(string $module, array $permissions, callable $defaultsFor, array $labels = [], string $group = '', array $scoped = [], ?callable $defaultScopesFor = null, array $extraScopes = [], ?ScreenModule $screen = null, array $requires = [], array $withoutScopes = []): void
    {
        self::$modules[$module] = ['permissions' => $permissions, 'defaults' => $defaultsFor, 'labels' => $labels, 'group' => $group, 'scoped' => $scoped, 'defaultScopes' => $defaultScopesFor, 'extraScopes' => $extraScopes, 'withoutScopes' => $withoutScopes, 'screen' => $screen, 'requires' => array_intersect_key($requires, array_flip($permissions))];
    }

    /**
     * Module of the screen a permission belongs to (Core rights: Admin);
     * null for an unknown permission or a module registered without one.
     */
    public static function screenModule(string $permission): ?ScreenModule
    {
        if (in_array($permission, self::core(), true)) {
            return ScreenModule::Admin;
        }
        foreach (self::$modules as $module) {
            if (in_array($permission, $module['permissions'], true)) {
                return $module['screen'];
            }
        }

        return null;
    }

    /**
     * The groups of a screen module (group label => permissions, catalogue
     * order), sorted as ScreenModule::groupOrder(); unknown groups last.
     *
     * @return array<string, list<string>>
     */
    public static function groupsOf(ScreenModule $screen): array
    {
        $groups = [];
        foreach (self::all() as $permission) {
            if (self::screenModule($permission) !== $screen) {
                continue;
            }
            $groups[self::label($permission)['group'] ?? ''][] = $permission;
        }
        $order = array_flip($screen->groupOrder());
        uksort($groups, fn (string $a, string $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        return $groups;
    }

    /**
     * The prerequisite of a permission (granted with it, revoked before
     * it), null when it has none.
     */
    public static function requires(string $permission): ?string
    {
        foreach (self::$modules as $module) {
            if (isset($module['requires'][$permission])) {
                return $module['requires'][$permission];
            }
        }

        return null;
    }

    /**
     * The permissions whose prerequisite is the given one.
     *
     * @return list<string>
     */
    public static function dependents(string $permission): array
    {
        $dependents = [];
        foreach (self::$modules as $module) {
            foreach ($module['requires'] as $dependent => $prerequisite) {
                if ($prerequisite === $permission) {
                    $dependents[] = $dependent;
                }
            }
        }

        return $dependents;
    }

    /**
     * Forgets a module (tests registering a fake one).
     */
    public static function unregisterModule(string $module): void
    {
        unset(self::$modules[$module]);
    }

    public static function isScoped(string $permission): bool
    {
        foreach (self::$modules as $module) {
            if (in_array($permission, $module['scoped'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The scopes a permission may carry: none for an unscoped one; own, das
     * and all for a scoped one, plus those its module declared for it
     * (« Ses séances » for the séances and attendance of the Sessions
     * module). The « Rôles et droits » screen offers these only, and
     * Scopes::of never applies another one.
     *
     * @return list<AccessScope>
     */
    public static function scopesFor(string $permission): array
    {
        if (! self::isScoped($permission)) {
            return [];
        }
        $scopes = [AccessScope::Own, AccessScope::Das, AccessScope::All];
        foreach (self::$modules as $module) {
            $scopes = array_values(array_filter($scopes, fn (AccessScope $s) => ! in_array($s, $module['withoutScopes'][$permission] ?? [], true)));
            foreach ($module['extraScopes'][$permission] ?? [] as $extra) {
                if (! in_array($extra, $scopes, true)) {
                    $scopes[] = $extra;
                }
            }
        }

        return $scopes;
    }

    public static function allowsScope(string $permission, AccessScope $scope): bool
    {
        return in_array($scope, self::scopesFor($permission), true);
    }

    /**
     * Default scope of the scoped permissions for a role (permission => scope).
     *
     * @return array<string, AccessScope>
     */
    public static function defaultScopesFor(Role $role): array
    {
        $role = self::defaultsSource($role);
        $scopes = [];
        foreach (self::$modules as $module) {
            if ($module['defaultScopes'] !== null) {
                $scopes = [...$scopes, ...($module['defaultScopes'])($role)];
            }
        }

        return $scopes;
    }

    /**
     * French label, explanation and theme of a permission; null when its
     * module gave none.
     *
     * @return array{label: string, description: string, group: string}|null
     */
    public static function label(string $permission): ?array
    {
        if (isset(self::CORE_LABELS[$permission])) {
            $group = self::CORE_GROUP;
            foreach (self::CORE_GROUPS as $name => $permissions) {
                if (in_array($permission, $permissions, true)) {
                    $group = $name;
                }
            }

            return ['label' => self::CORE_LABELS[$permission][0], 'description' => self::CORE_LABELS[$permission][1], 'group' => $group];
        }
        foreach (self::$modules as $module) {
            if (in_array($permission, $module['permissions'], true) && isset($module['labels'][$permission])) {
                return ['label' => $module['labels'][$permission][0], 'description' => $module['labels'][$permission][1], 'group' => $module['group']];
            }
        }

        return null;
    }

    /**
     * Core permissions, then each module's, in registration order.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $all = self::core();

        foreach (self::$modules as $module) {
            array_push($all, ...$module['permissions']);
        }

        return array_values(array_unique($all));
    }

    /**
     * Default matrix: applied when a tenant's role is created, and offered
     * once to existing roles when it grows (PermissionSync).
     *
     * @return list<string>
     */
    public static function defaultsFor(Role $role): array
    {
        $role = self::defaultsSource($role);
        $defaults = match ($role) {
            Role::AdminOrganisme => self::core(),
            Role::Direction => [self::AUDIT_VIEW, self::EXPORTS_RUN],
            default => [],
        };

        foreach (self::$modules as $module) {
            array_push($defaults, ...($module['defaults'])($role));
        }

        return array_values(array_unique($defaults));
    }

    /**
     * The role whose defaults a system role takes: « Admin (bureau) »
     * (commercial) has, for now, the direction's rights and scopes.
     */
    private static function defaultsSource(Role $role): Role
    {
        return $role === Role::Commercial ? Role::Direction : $role;
    }

    /**
     * @return list<string>
     */
    private static function core(): array
    {
        return [
            self::USERS_MANAGE,
            self::ROLES_MANAGE,
            self::COMPANIES_MANAGE,
            self::REFERENCES_MANAGE,
            self::CONNECTORS_MANAGE,
            self::AUDIT_VIEW,
            self::SETTINGS_SECURITY,
            self::SETTINGS_MAIL_TEMPLATES,
            self::SETTINGS_DOCUMENT_TEXTS,
            self::SETTINGS_AUTOMATION,
            self::SETTINGS_CUSTOM_FIELDS,
            self::SETTINGS_GDPR,
            self::SETTINGS_SANDBOX,
            self::EXPORTS_RUN,
            self::TRASH_MANAGE,
            self::BACKUPS_MANAGE,
        ];
    }
}
