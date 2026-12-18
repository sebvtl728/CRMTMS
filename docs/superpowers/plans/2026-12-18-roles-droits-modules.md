# Rôles et droits : modules, activation en masse et droits plus fins — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** l'écran Administration › Rôles et droits devient « un rôle à la fois » (liste des rôles à gauche, 5 modules à droite avec interrupteur d'activation en masse et cases fines), les droits trop larges (`admissions.candidatures.update`, `admissions.sensitive.view`, `settings.manage`) sont découpés, `questionnaires.view` prend un périmètre, et la barre latérale est rangée selon les 5 modules — sans qu'aucun utilisateur perde un accès à la mise à jour.

**Architecture :** Core déclare un enum `ScreenModule` (CRM, Formations, Finances, Qualité, Admin) ; chaque module le passe à `Permissions::registerModule(screen:, requires:)` avec ses prérequis (« Consulter … »). `RoleMatrix` applique la règle de dépendance (§ 8.2) et l'activation en masse d'un module (§ 8.3) ; une seule migration accorde les nouveaux droits à qui avait l'ancien (même périmètre), les inscrit comme offerts et retire `settings.manage`. L'écran React reprend le schéma de la page Référentiels.

**Tech Stack :** Laravel 12 / PHP 8.4, spatie/laravel-permission, PostgreSQL 17 (RLS), Inertia + React 19 / TS + Tailwind/shadcn (Radix), Pest, Playwright.

**Spec :** `docs/superpowers/specs/2026-12-18-roles-droits-modules-design.md` (fait autorité ; § 5, § 6, § 7 et surtout § 8 = décisions contraignantes ; § 9 = laissé au constructeur, tranché ici). Notes de modules : `tms/app/Modules/{Core,Admissions,Questionnaires,Sessions,Finance,Marches,Crm}/CLAUDE.md`. Design : `DESIGN.md` (racine).

**Tests :** toutes les commandes `php artisan test …` se lancent **par la skill `tms-worktree-tests`** (pile Docker sur ce worktree `.claude/worktrees/roles`). Seulement les tests ciblés de la tâche ; pint et phpstan par la même skill avant chaque commit ; `docker compose run --rm vite sh -c "npm run lint && npm run types && npm run build"` pour les tâches React.

## Global Constraints

- Interface, libellés, explications, messages et statuts en **français** ; libellés exacts donnés dans les tâches (copie à respecter).
- Jamais un test sur un nom de rôle dans le code (`AdmissionsVisibility`, `Scopes`…) : tout passe par un droit et son périmètre ; les tests, eux, utilisent les rôles système.
- Périmètres : seulement `own` / `das` / `all`, plus `trainer` (« Ses séances ») **seulement** là où un module le déclare (`extraScopes`) — désormais aussi `questionnaires.view`.
- **Aucune perte d'accès** : chaque nouveau droit est accordé à chaque rôle (et utilisateur en droit direct) qui détenait l'ancien, avec la **même** ligne de périmètre ; inscrit dans `role_permission_defaults_applied` pour **tous** les rôles de chaque organisme (comme `2027_02_04_000003_grant_follow_up_booklets_right.php`).
- Les droits par défaut des rôles système (`Permissions.php` de chaque module) doivent égaler exactement ce que la migration accorde à un rôle système jamais modifié (sinon « Modifié » s'affiche à tort).
- Verrous : `Permissions::LOCKED` (`users.manage`, `roles.manage`, `connectors.manage`) jamais accordés ni retirés depuis l'écran, ni par l'interrupteur de module ; le rôle administrateur reste non modifiable (`RoleMatrix::editable()`).
- Frontières : Core n'importe aucun module ; Marches nomme les droits Admissions par leur **chaîne** ; Questionnaires lit Sessions par `Sessions\Public\Surveys` seulement (`tests/Arch/ModuleBoundariesArchTest.php`).
- Guide : chaque droit (et chaque périmètre) ouvre au moins une section dont il est le **premier** droit requis (`tests/Arch/UserGuideCoverageTest.php`) ; aucun nom technique de droit dans le Markdown du guide.
- Migration : une seule, `tms/database/migrations/2027_02_23_000005_split_roles_rights.php` (revérifier `ls tms/database/migrations | tail -1` au moment d'écrire ; aujourd'hui `2027_02_23_000004_…`), noms de droits **littéraux** (jamais les constantes), jouée par `php artisan migrate --database=pgsql_owner`, idempotente, par organisme sous RLS.
- DESIGN.md sur l'écran : **jamais** `font-medium` (graisse 500), jamais `uppercase` + `tracking-*` ; titres et texte fort `font-semibold` ; sélection = `bg-muted text-primary font-semibold` ; texte secondaire `text-muted-foreground` ; danger = tokens `destructive` ; aucune couleur ni valeur en dur hors tokens Tailwind/shadcn.

## Review Focus

1. **Rôle personnalisé créé « copie de » un rôle système avant la mise à jour** (il a `settings.manage` ou `admissions.candidatures.update` sur « Ses fiches ») : il reçoit les nouveaux droits avec le même périmètre `own`. Test dans la tâche 6 (`copies the scope of the old right onto every new right, custom roles included`).
2. **Droit accordé en direct à un utilisateur** (`model_has_permissions`, hors rôle) : les nouveaux droits le suivent aussi. Test dans la tâche 6 (`follows the old right granted directly to a user`).
3. **Inscrire à l'info collective sur le DAS de la réunion sans `candidatures.update`** : la création de personne et de candidature par « Ajouter une personne » et par « Valider » ne repasse par aucun contrôle de `candidatures.update`. Tests dans la tâche 3 (`lets an assistant register without scanning`, `validates received entries with the validate right only`).
4. **Décocher « Consulter les infos collectives » puis recharger** : le serveur a aussi retiré organiser/valider/scanner (pas de combinaison inutile restée en base). Test dans la tâche 7 (`revokes the dependents with their prerequisite`).
5. **Formateur avec « Résultats des questionnaires » sur « Ses séances »** : il reste « formateur seul » (`Scopes::trainerOnly`) et voit l'entrée dans son menu réduit, limitée à ses sessions. Tests dans la tâche 5 (`keeps a trainer trainer-only with the questionnaires on his séances`) et la tâche 9 (entrée du menu formateur).

---

## Inventaire : qui garde quoi (référence pour les tâches 2 à 5)

### A. `admissions.candidatures.update` (routes, `tms/routes/admissions.php`)

| Route (nom) | Méthode / URI | Nouveau droit (middleware `can:`) | Contrôle dans le contrôleur |
|---|---|---|---|
| `admissions.candidatures.lookup.organisations`, `.lookup.people`, `.people.store` | GET/POST `lookup/*`, `people` | `admissions.candidatures.update` (inchangé) | — |
| `.create`, `.store`, `.update`, `.status`, `.files.store`, `.files.destroy`, `.alternance.update`, `.alternance.destroy`, `.dispenses.update`, `.dossier.defaults`, `.dossier.store` | — | `admissions.candidatures.update` (inchangé) | `authorizeOn(UPDATE)` inchangé |
| `.online.grade` | PUT `{candidature}/online-attempts/{attempt}/grades` | `admissions.positioning.manage` | `authorizeOn($user, POSITIONING_MANAGE, $candidature)` |
| `.positioning.link`, `.positioning.send` | POST `{candidature}/positioning/*` | `admissions.positioning.manage` | `authorizeOn(POSITIONING_MANAGE)` |
| `admissions.info-meetings.create`, `.store` | GET `create`, POST `/` | `admissions.info_meetings.manage` | `InfoMeetingWriter` : `allowsDas($by, INFO_MEETINGS_MANAGE, $dasId)` |
| `.edit`, `.update` | — | `admissions.info_meetings.manage` | `authorizeOn(INFO_MEETINGS_MANAGE)` |
| `.registrations.attendance`, `.registrations.destroy` | PUT/DELETE `registrations/{id}` | `admissions.info_meetings.manage` | idem |
| `.invitations.show`, `.invitations.email`, `.invitations.email-all`, `.invitations.convocations` | — | `admissions.info_meetings.manage` | `InfoMeetingInvitationController:98` → MANAGE |
| `.registrations.pathway`, `.registrations.move`, `.registrations.remind`, `.absents.move`, `.absents.remind` | POST | `admissions.info_meetings.manage` | `authorizeFollowUp` → MANAGE |
| `.follow-up.tests` (« Envoyer le test à tous ») | POST | `admissions.positioning.manage` | `authorizeOn(POSITIONING_MANAGE, $meeting)` + suite ouverte |
| `.link.store`, `.link.destroy` | POST/DELETE `link` | `admissions.info_meetings.manage` | `InfoMeetingLinkController` → MANAGE |
| `.entries.store` (« Ajouter une personne ») | POST `entries` | `admissions.info_meetings.manage` | `authorizeOn(MANAGE)` |
| `.entries.validate-all`, `.entries.preview`, `.entries.validate`, `.entries.update`, `.entries.discard` | — | `admissions.info_meetings.validate` | `authorizeOn(VALIDATE)` |
| `.id-scan.store`, `.id-scan.show`, `.id-scan.destroy` | — | `admissions.id_scan` (sans périmètre ; la réunion est atteinte par la liaison de route) | — |
| `.index`, `.show` | GET | `admissions.info_meetings.view` | liste : `infoMeetings($q, $user, INFO_MEETINGS_VIEW)` |
| `.destroy` | DELETE | `admissions.candidatures.delete` (inchangé) | inchangé |

### B. `admissions.candidatures.update` / `CANDIDATURES_VIEW` hors routes

| Fichier (ligne actuelle) | Aujourd'hui | Nouveau |
|---|---|---|
| `AdmissionsServiceProvider.php:183-195` (`Route::bind('infoMeeting')`) | `infoMeetings($query, $user)` = VIEW candidatures | `infoMeetings($query, $user, INFO_MEETINGS_VIEW)` |
| `AdmissionsVisibility::infoMeetings()` / `allowsInfoMeeting()` défaut | `CANDIDATURES_VIEW` | défaut `INFO_MEETINGS_VIEW` |
| `InfoMeetingController:39` `can.create` | UPDATE | `INFO_MEETINGS_MANAGE` |
| `InfoMeetingController:29` (index) | défaut | `INFO_MEETINGS_VIEW` (défaut changé) |
| `InfoMeetingPresenter:75` `entry_form` | UPDATE | `INFO_MEETINGS_MANAGE` |
| `InfoMeetingPresenter:81,83` `can_mark_attendance`, `can_follow_up` | UPDATE | `INFO_MEETINGS_MANAGE` |
| `InfoMeetingPresenter:87` `can.update` | UPDATE | renommé `can.manage` (MANAGE) ; ajouter `can.validate` (VALIDATE), `can.id_scan` (`$user->can(ID_SCAN)`), `can.send_tests` (POSITIONING_MANAGE sur la réunion) |
| `InfoMeetingPresenter:278` `nextMeetings` | UPDATE | `INFO_MEETINGS_MANAGE` |
| `InfoMeetingFollowUp:183` | UPDATE | `INFO_MEETINGS_MANAGE` |
| `InfoMeetingWriter:111` | `allowsDas(UPDATE)` | `allowsDas(INFO_MEETINGS_MANAGE)` |
| `InfoMeetingRegistrations::offered()` (l. 36), `::check()` (l. 56) | VIEW candidatures | `INFO_MEETINGS_VIEW` |
| `EntryReviewController` (6 appels) | UPDATE | `store` → MANAGE ; `validateAll`, `preview`, `approve`, `update`, `discard` → VALIDATE |
| `AdmissionsTodo:47-49` (`info_meeting_entries`) | UPDATE | `INFO_MEETINGS_VALIDATE` |
| `AdmissionsTodo:53` (`info_meeting_follow_up`) | UPDATE | `INFO_MEETINGS_MANAGE` |
| `AdmissionsTodo:43`, `DossierToCreateBadge:23`, `AdmissionsServiceProvider:105`, `CandidaturesBlock:47`, `CandidatureListQuery:126`, `CandidatureWriter:230`, `CandidatureController:68,128,155,161,183`, `CandidatureStatusController`, `DossierCreationController`, `CandidatureFileController:28,74`, `DispensesController`, `AlternanceController` | UPDATE | **inchangé** |
| `CandidatureController:172` `positioning.attempt` (correction), `:174` `link`, `:175` `can_send` | UPDATE | `POSITIONING_MANAGE` (`AdmissionsVisibility::allows`) |
| `OnlineReviewController:34`, `PositioningController:18,28` | UPDATE | `POSITIONING_MANAGE` |
| `AdmissionsServiceProvider::guideSections()` | `admissions.positioning` [UPDATE, VIEW] ; `admissions.info_meetings` [UPDATE, VIEW] | [POSITIONING_MANAGE, VIEW] ; [INFO_MEETINGS_MANAGE, INFO_MEETINGS_VIEW] + nouvelles sections (tâche 3) |

### C. `admissions.sensitive.view` (tâche 4)

| Fichier (ligne actuelle) | Donnée | Nouveau droit |
|---|---|---|
| `CandidaturePresenter:102-105` | rqth / adaptation_needs / interview_report | chacun son droit (`Candidature::SENSITIVE_RIGHTS`) |
| `CandidaturePresenter:90`, `CandidatureFileController:84` | fichier `interview` (PDF) | `admissions.interview_report.view` |
| `CandidatureWriter:111-112` | champs ignorés sans droit | par champ |
| `CandidatureController:157` `can.sensitive` | — | remplacé par `can.rqth`, `can.adaptation`, `can.interview_report`, `can.nir` |
| `CandidatureController:200` archivage PDF | compte rendu | `admissions.interview_report.view` |
| `CandidatureController:95,148`, `CandidatureWriter:201`, `EntryReview:367`, `EntryReview:457`, `InfoMeetingPresenter:75` (`withNir`), `CustomFieldValues` | NIR (champ personnalisé de type NIR, « Votre situation ») | `admissions.sensitive.view` (inchangé, via `AdmissionsVisibility::nir()`) |
| `CerfaSheet:73,101` | RQTH du Cerfa | `admissions.rqth.view` |
| `Marches\Region\RegionAccess::SENSITIVE` + `RegionFormController:51,88,120,130` + `RegionEntryForms::save(..., bool $sensitive)` | NIR et BOE de la fiche Région | NIR → `admissions.sensitive.view` ; BOE → `admissions.rqth.view` |
| `Crm\People\Person::NIR_PERMISSION`, `Sessions\Public\EntryFacts` | NIR | inchangé |
| `AdmissionsServiceProvider:231` export RGPD | — | `[CANDIDATURES_VIEW, SENSITIVE_VIEW, RQTH_VIEW, ADAPTATION_VIEW, INTERVIEW_REPORT_VIEW]` |
| `resources/js/pages/admissions/candidatures/show.tsx:31,226,643,686` | `can.sensitive` | `can.rqth` / `can.adaptation` / `can.interview_report` par champ |
| `resources/js/components/marches/region-entry-form-dialog.tsx` | `can.sensitive` | `can.nir` (NIR) et `can.boe` (BOE) |

### D. `settings.manage` (tâche 2)

| Où | Écran | Nouveau droit |
|---|---|---|
| `routes/security.php:6` | Sécurité | `settings.security` |
| `routes/mail-templates.php:7` | Modèles d'e-mails | `settings.mail_templates` |
| `routes/documents.php:8` | Modèles de documents | `settings.document_texts` |
| `routes/automation.php:7` | Automatismes | `settings.automation` |
| `routes/custom-fields.php:7` | Champs personnalisés | `settings.custom_fields` |
| `routes/crm.php:77` (`crm.gdpr.retention`, avec `can:crm.gdpr`) + `Crm\Gdpr\GdprController:63` `can_update` | Durée de conservation RGPD | `settings.gdpr` |
| `routes/sandbox.php:7` | Bac à sable | `settings.sandbox` |
| `routes/crm-settings.php:10` | Réglages du CRM | `crm.settings` |
| `routes/sessions.php:38` | Règle d'abandon et suivi | `sessions.settings` |
| `routes/admissions.php:70` | Livret d'apprentissage | `admissions.settings` |
| `routes/finance.php:14` | Réglages de facturation | `finance.settings` |
| `routes/marches.php:98` | Réglages des marchés | `marches.settings` |
| `GuideServiceProvider:69` / `:74` | sections `core.admin.settings` / `core.admin.mail-templates` | `settings.security` / `settings.mail_templates` |
| `AdmissionsServiceProvider:259`, `FinanceServiceProvider:155` | sections réglages | `admissions.settings`, `finance.settings` |
| `app-sidebar.tsx:101,137-152` | entrées | droit de l'écran (tâche 9) |
| docblocs (`SecuritySettingsController`, `MailTemplateController`, `SandboxController`, `CustomFieldController`, `AutomationSettingsController`, `MarchesSettingsController`, `CrmSettingsController`, `GdprController`, `AbandonRuleController`, `BookletSettingsController`, `FinanceSettingsController`, `DocumentTextController`, `routes/admissions.php:31`) | — | nommer le nouveau droit |

### E. `questionnaires.view` (tâche 5)

| Où | Nouveau |
|---|---|
| `routes/questionnaires.php:44` | inchangé (`can:questionnaires.view`) |
| `SurveyOverviewController::index`/`export` | lignes et formations proposées limitées à `Surveys::sessionIdsInScope($user, 'questionnaires.view')` |
| `SurveyMeasures` (Qualiopi) | inchangé : tout l'organisme |
| `QuestionnairesServiceProvider:68` export RGPD | inchangé : exige « Tout » |

---

### Task 1: Catalogue rangé par module d'écran, avec prérequis

**Files:**
- Create: `tms/app/Modules/Core/Access/ScreenModule.php`
- Modify: `tms/app/Modules/Core/Access/Permissions.php`
- Modify: `registerModule` callers — `tms/app/Modules/{Crm,Catalogue,Sessions,Finance,Admissions,Qualite,Documents,Questionnaires,Marches}/*ServiceProvider.php` and their `Permissions.php` (add `requires()` ; Finance and Qualite group renames)
- Test: `tms/tests/Feature/Core/Access/ScreenModulesTest.php` (new), `tms/tests/Feature/Core/AccessTest.php` (order of `Permissions::all()` unchanged — keep green)

**Interfaces:**
- Produces:
  - `enum ScreenModule: string { Crm = 'crm'; Formations = 'formations'; Finances = 'finances'; Qualite = 'qualite'; Admin = 'admin' }` with `label(): string` (`'CRM'`, `'Formations'`, `'Finances'`, `'Qualité'`, `'Admin'`) and `groupOrder(): list<string>` (exact § 6 order, below).
  - `Permissions::registerModule(..., array $extraScopes = [], ?ScreenModule $screen = null, array $requires = [])` — `$requires`: dependent permission => prerequisite permission (keys filtered to `$permissions` by callers).
  - `Permissions::screenModule(string $permission): ?ScreenModule` (Core rights → `Admin`).
  - `Permissions::groupsOf(ScreenModule $module): array<string, list<string>>` group label => permissions in catalogue order, groups sorted by `groupOrder()` (unknown groups last).
  - `Permissions::requires(string $permission): ?string` and `Permissions::dependents(string $permission): list<string>`.
  - Core groups: `Permissions::CORE_GROUPS` (group => permissions) replaces the single `CORE_GROUP` for labels: `'Utilisateurs et rôles' => [users.manage, roles.manage]`, `'Sociétés' => [companies.manage]`, `'Référentiels' => [references.manage]`, `'Connecteurs' => [connectors.manage]`, `'Paramètres' => [settings.manage]` (settings.* in task 2), `'Journal' => [audit.view]`, `'Exports système' => [exports.run]`, `'Corbeille' => [trash.manage]`, `'Sauvegardes' => [backups.manage]`. Keep `CORE_GROUP` only if still referenced; `label()['group']` returns the Core group.

`groupOrder()` values (exact):
- Crm: `Entreprises et personnes`, `Opportunités`, `Devis`, `Actions et agenda`, `Chiffre d'affaires`, `Tableaux de bord`, `Imports, exports et RGPD`, `Réglages du CRM`
- Formations: `Catalogue`, `Candidats`, `Infos collectives`, `Données sensibles des candidats`, `Sessions et inscriptions`, `Dossiers`, `Planning et présences`, `Formateurs et salles`, `Livrets`, `Documents`, `Réglages des formations`
- Finances: `Factures`, `Règlements et financeurs`, `Marchés publics`, `Réglages de facturation et des marchés`
- Qualite: `Qualiopi`, `Questionnaires`
- Admin: the nine Core groups above, in that order.

Group renames in this task: Admissions `'Candidatures'` → `'Candidats'`; Qualite `GROUP = 'Qualiopi'`; Finance splits into `GROUPS = ['Factures' => [VIEW, MANAGE, VALIDATE], 'Règlements et financeurs' => [PAYMENTS, FUNDERS_VIEW, FUNDERS_MANAGE]]` registered in a loop like Sessions (registry keys `finance.invoices`, `finance.payments`).

Screen of each caller: Crm → `Crm` ; Catalogue, Admissions, Sessions, Documents → `Formations` ; Finance, Marches → `Finances` ; Qualite, Questionnaires → `Qualite`.

Prerequisites declared now (each module `Permissions::requires(): array<string, string>`):
- Crm: `crm.fiches.update`, `crm.fiches.delete`, `crm.merge` → `crm.fiches.view` ; `crm.opportunities.update|delete` → `crm.opportunities.view` ; `crm.quotes.update|delete` → `crm.quotes.view` ; `crm.activities.update|delete|team` → `crm.activities.view` ; `crm.revenue.manage` → `crm.revenue.view`.
- Catalogue: `catalogue.manage|delete` → `catalogue.view`.
- Admissions: `admissions.candidatures.update|delete`, `admissions.sensitive.view` → `admissions.candidatures.view`.
- Sessions: `sessions.dossiers.update|delete` → `sessions.dossiers.view` ; `sessions.sessions.update|delete` → `sessions.sessions.view` ; `sessions.seances.manage`, `sessions.attendance.manage|close|advance_entry` → `sessions.seances.view`.
- Finance: `finance.invoices.manage|validate` → `finance.invoices.view` ; `finance.funders.manage` → `finance.funders.view`.
- Marches, Qualite, Documents: `*.manage` → `*.view`. Questionnaires: none.

- [ ] **Step 1: Write the failing tests** in `ScreenModulesTest.php`:

```php
it('files every permission under one of the five modules', function () {
    $orphans = array_values(array_filter(Permissions::all(), fn (string $p) => Permissions::screenModule($p) === null));
    expect($orphans)->toBe([]);
});

it('files the groups of each module in the order of the screen', function () {
    expect(array_keys(Permissions::groupsOf(ScreenModule::Formations)))->toBe(['Catalogue', 'Candidats', 'Données sensibles des candidats', 'Sessions et inscriptions', 'Dossiers', 'Planning et présences', 'Formateurs et salles', 'Livrets', 'Documents'])
        ->and(array_keys(Permissions::groupsOf(ScreenModule::Finances)))->toBe(['Factures', 'Règlements et financeurs', 'Marchés publics'])
        ->and(array_keys(Permissions::groupsOf(ScreenModule::Qualite)))->toBe(['Qualiopi', 'Questionnaires'])
        ->and(Permissions::groupsOf(ScreenModule::Admin)['Utilisateurs et rôles'])->toBe(['users.manage', 'roles.manage'])
        ->and(Permissions::screenModule('crm.export'))->toBe(ScreenModule::Crm);
});

it('declares the prerequisite of each right', function () {
    expect(Permissions::requires('crm.quotes.update'))->toBe('crm.quotes.view')
        ->and(Permissions::requires('sessions.attendance.manage'))->toBe('sessions.seances.view')
        ->and(Permissions::requires('crm.import'))->toBeNull()
        ->and(Permissions::dependents('crm.activities.view'))->toEqualCanonicalizing(['crm.activities.update', 'crm.activities.delete', 'crm.activities.team']);
});

it('keeps every prerequisite inside the catalogue and the same module', function () { /* foreach all(): requires ∈ all() and same screenModule */ });

it('gives every system role defaults that satisfy the prerequisites', function () {
    foreach (Role::cases() as $role) {
        $defaults = Permissions::defaultsFor($role);
        foreach ($defaults as $p) {
            $r = Permissions::requires($p);
            expect($r === null || in_array($r, $defaults, true))->toBeTrue("{$role->value}: {$p} sans {$r}");
        }
    }
});
```

- [ ] **Step 2: Run** `php artisan test --filter=ScreenModulesTest` — expected FAIL (`Class "App\Modules\Core\Access\ScreenModule" not found`).
- [ ] **Step 3: Implement** `ScreenModule`, the new `registerModule` parameters (named arguments at call sites), `screenModule()`, `groupsOf()`, `requires()`, `dependents()`, `CORE_GROUPS`, each module's `requires()` and screen, the group renames. `RoleController::index` keeps working (it still reads `label()['group']`).
- [ ] **Step 4: Run** `php artisan test --filter='ScreenModulesTest|AccessTest|PermissionSyncTest|RoleScreenTest|UserGuideCoverageTest'` — PASS (update any assertion that named the old groups `Candidatures`, `Qualité`, `Administration`).
- [ ] **Step 5: Commit** — `feat(access): file every right under a screen module with its prerequisite`

---

### Task 2: `settings.manage` découpé en un droit par écran

**Files:**
- Modify: `tms/app/Modules/Core/Access/Permissions.php` (7 constants, labels, `CORE_GROUPS['Paramètres']`, `core()`, `WARNINGS`, `TWO_FACTOR_ADVISED`)
- Modify: `tms/app/Modules/{Crm,Sessions,Admissions,Finance,Marches}/Permissions.php` (+ `SETTINGS` constant, group, defaults) and their providers
- Modify: the 12 route groups and code of inventory **D** ; `tms/app/Modules/Core/Guide/GuideServiceProvider.php`, `AdmissionsServiceProvider.php`, `FinanceServiceProvider.php`, `MarchesServiceProvider.php`, `CrmServiceProvider.php`, `SessionsServiceProvider.php` (guide sections)
- Create guide pages: `tms/resources/guide/administration/{automatismes,champs-personnalises,modeles-documents,bac-a-sable,conservation-rgpd,reglages-crm}.md`, `tms/resources/guide/sessions/regle-abandon.md`, `tms/resources/guide/marches/reglages.md` (move the matching paragraphs out of `administration/parametres.md` / `candidats/reglages.md`; each starts with `# `)
- Test: `tms/tests/Feature/Core/Access/SettingsRightsTest.php` (new) ; update the 15 test files naming `settings.manage` (list: `grep -rl "settings.manage\|SETTINGS_MANAGE" tms/tests`) to the right of their screen — except `BackupsPermissionMigrationTest`, which keeps the old name but must create it first (`Permission::findOrCreate('settings.manage', 'web')`) because task 6 deletes it.

**Interfaces:**
- Produces constants: Core `SETTINGS_SECURITY = 'settings.security'`, `SETTINGS_MAIL_TEMPLATES = 'settings.mail_templates'`, `SETTINGS_DOCUMENT_TEXTS = 'settings.document_texts'`, `SETTINGS_AUTOMATION = 'settings.automation'`, `SETTINGS_CUSTOM_FIELDS = 'settings.custom_fields'`, `SETTINGS_GDPR = 'settings.gdpr'`, `SETTINGS_SANDBOX = 'settings.sandbox'` ; `Crm\Permissions::SETTINGS = 'crm.settings'` (group `Réglages du CRM`) ; `Sessions\Permissions::SETTINGS = 'sessions.settings'` and `Admissions\Permissions::SETTINGS = 'admissions.settings'` (group `Réglages des formations`) ; `Finance\Permissions::SETTINGS = 'finance.settings'` and `Marches\Permissions::SETTINGS = 'marches.settings'` (group `Réglages de facturation et des marchés`).
- `settings.manage` stays in the catalogue (unused) until task 6 retires it.
- Defaults: **administrator only** for all 12 (Core `core()` ; each module's `Role::AdminOrganisme`). Watch Finance: `Role::Direction => self::all()` must become `array_values(array_diff(self::all(), [self::SETTINGS]))` ; Marches adds `SETTINGS` to the administrator only. No prerequisite.
- `WARNINGS`/`TWO_FACTOR_ADVISED`: remove `settings.manage`, add `settings.security`, `settings.gdpr`, `settings.sandbox`.

Labels (exact):

| Droit | Libellé | Explication |
|---|---|---|
| `settings.security` | Gérer la sécurité | Régler la sécurité de l'organisme (déconnexion après inactivité…). |
| `settings.mail_templates` | Gérer les modèles d'e-mails | Modifier les textes des e-mails envoyés au nom de l'organisme, dont l'invitation. |
| `settings.document_texts` | Gérer les modèles de documents | Modifier les textes des documents de formation (convention, convocation, attestation…). |
| `settings.automation` | Gérer les automatismes | Régler les délais des envois automatiques et les lancer à la main. |
| `settings.custom_fields` | Gérer les champs personnalisés | Ajouter et modifier les informations complémentaires des candidatures et des formations. |
| `settings.gdpr` | Régler la conservation RGPD | Fixer la durée de conservation des données personnelles avant anonymisation. |
| `settings.sandbox` | Gérer le bac à sable | Remettre à zéro les données de démonstration (installation locale seulement). |
| `crm.settings` | Régler le CRM | Délais de relance et réglages des tableaux de bord commerciaux. |
| `sessions.settings` | Régler l'abandon et le suivi | Fixer la règle d'abandon des stagiaires et le suivi après la formation. |
| `admissions.settings` | Régler le livret d'apprentissage | Textes, annexes et réglages du livret d'apprentissage. |
| `finance.settings` | Régler la facturation | Valeurs par défaut de la facturation de l'organisme. |
| `marches.settings` | Régler les marchés publics | Délais d'alerte avant la fin d'un marché et avant la date limite d'un appel d'offres. |

Warnings (exact): security « Droit de niveau administrateur : sécurité des sessions de tout l'organisme. » ; gdpr « Droit de niveau administrateur : durée de conservation des données personnelles avant anonymisation. » ; sandbox « Droit de niveau administrateur : remet à zéro les données du bac à sable. »

Guide sections (key → first right): `core.admin.settings` → `settings.security` ; `core.admin.mail-templates` → `settings.mail_templates` ; new `core.admin.document-texts`, `core.admin.automation`, `core.admin.custom-fields`, `core.admin.gdpr-retention`, `core.admin.sandbox` (chapter `Administration`) ; new `crm.settings`, `sessions.settings`, `marches.settings` ; existing `admissions.settings` → `admissions.settings`, `finance.settings` → `finance.settings`.

- [ ] **Step 1: Write the failing tests** in `SettingsRightsTest.php`:

```php
dataset('settings screens', [
    ['admin.security.', 'settings.security'], ['admin.mail-templates.', 'settings.mail_templates'],
    ['admin.document-texts.', 'settings.document_texts'], ['admin.automation.', 'settings.automation'],
    ['admin.custom-fields.', 'settings.custom_fields'], ['crm.gdpr.retention', 'settings.gdpr'],
    ['admin.sandbox.', 'settings.sandbox'], ['admin.crm-settings.', 'crm.settings'],
    ['admin.abandon-rule.', 'sessions.settings'], ['admin.booklet.', 'admissions.settings'],
    ['finance.settings.', 'finance.settings'], ['admin.marches-settings.', 'marches.settings'],
]);

it('guards every former settings screen by its own right', function (string $prefix, string $right) {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), $prefix));
    expect($routes)->not->toBeEmpty();
    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain("can:{$right}")->not->toContain('can:settings.manage');
    }
})->with('settings screens');

it('opens the security page with settings.security alone', function () {
    $this->actingAs(userWithPermissions(['settings.security']))->get('/admin/security')->assertOk();
    $this->actingAs(userWithPermissions(['settings.mail_templates']))->get('/admin/security')->assertForbidden();
});

it('names settings.manage nowhere but the catalogue', function () { /* scan app/, routes/, resources/js: only Core/Access/Permissions.php */ });

it('gives the twelve settings rights to the administrator only', function () {
    foreach (Role::cases() as $role) {
        $held = array_intersect(SETTINGS_RIGHTS, Permissions::defaultsFor($role));
        expect($held)->toBe($role === Role::AdminOrganisme ? SETTINGS_RIGHTS : []); // const list in the test
    }
});

it('warns a role without 2FA holding the security, GDPR or sandbox right', function () { /* TWO_FACTOR_ADVISED contains the three, not settings.manage */ });
```

- [ ] **Step 2: Run** `php artisan test --filter=SettingsRightsTest` — FAIL (middleware `can:settings.manage`).
- [ ] **Step 3: Implement** constants, labels, defaults, routes, `GdprController:63` (`can('settings.gdpr')`), guide sections and pages, docblocs of inventory D.
- [ ] **Step 4: Run** `php artisan test --filter='SettingsRightsTest|SecuritySettingsTest|MailTemplatesTest|SandboxResetTest|AutomationSettingsTest|CrmSettingsTest|AbandonRuleTest|CustomFieldsTest|BillingPlansTest|DocumentTextsTest|TodoSourcesTest|GuideReaderTest|RolesTest|RoleScreenTest|BackupsTest|AccessTest|UserGuideCoverageTest|ScreenModulesTest'` — PASS (add `Réglages des formations`, `Réglages du CRM`, `Réglages de facturation et des marchés` to the group-order expectations of task 1).
- [ ] **Step 5: Commit** — `feat(access): one right per settings screen instead of settings.manage`

---

### Task 3: Infos collectives, scan et tests de positionnement sortis de « Créer et modifier les candidatures »

**Files:**
- Modify: `tms/app/Modules/Admissions/Permissions.php`, `AdmissionsServiceProvider.php`, `AdmissionsVisibility.php`, `tms/routes/admissions.php`, every file of inventory **A** and **B**
- Modify: `tms/resources/js/pages/admissions/info-meetings/{index,show}.tsx`, `tms/resources/js/components/admissions/{info-meeting-entries,info-meeting-registrations,info-meeting-follow-up,info-meeting-qr}.tsx`, `tms/resources/js/pages/admissions/candidatures/show.tsx` (positioning `can_send` / `attempt` unchanged keys)
- Create guide pages: `tms/resources/guide/candidats/{consulter-les-infos-collectives,fiches-recues,scanner-une-piece-d-identite}.md`
- Test: `tms/tests/Feature/Admissions/InfoMeetings/InfoMeetingRightsTest.php` (new) ; keep `InfoMeetingScreensTest`, `InfoMeetingLifecycleTest`, `InfoMeetingRegistrationTest`, `EntryReviewTest`, `IdScanTest`, `InfoMeetingFollowUpTest`, `PositioningReceivedAlertTest` green (they use `assistant()` / system roles: defaults carry the new rights)

**Interfaces:**
- Consumes: `registerModule(screen:, requires:)` (task 1).
- Produces: `Admissions\Permissions::INFO_MEETINGS_VIEW = 'admissions.info_meetings.view'`, `INFO_MEETINGS_MANAGE = 'admissions.info_meetings.manage'`, `INFO_MEETINGS_VALIDATE = 'admissions.info_meetings.validate'`, `ID_SCAN = 'admissions.id_scan'`, `POSITIONING_MANAGE = 'admissions.positioning.manage'`.
  - `GROUPS`: `'Candidats' => [CANDIDATURES_VIEW, CANDIDATURES_UPDATE, CANDIDATURES_DELETE, POSITIONING_MANAGE]`, `'Infos collectives' => [INFO_MEETINGS_VIEW, INFO_MEETINGS_MANAGE, INFO_MEETINGS_VALIDATE, ID_SCAN]`, `'Données sensibles des candidats' => [SENSITIVE_VIEW]`, `'Réglages des formations' => [SETTINGS]`.
  - `scoped()` = Candidats + the three `info_meetings.*` (not `id_scan`) ; `defaultScopesFor(ResponsableDas)` = `das` on all of them.
  - Defaults: `AdminOrganisme` all ; `Direction` `[CANDIDATURES_VIEW, SENSITIVE_VIEW, INFO_MEETINGS_VIEW]` (+ task 4 rights) ; `ResponsableDas`, `ChargeRelations`, `Assistant` `[CANDIDATURES_VIEW, CANDIDATURES_UPDATE, INFO_MEETINGS_VIEW, INFO_MEETINGS_MANAGE, INFO_MEETINGS_VALIDATE, ID_SCAN, POSITIONING_MANAGE]`.
  - `requires()`: + `INFO_MEETINGS_MANAGE|VALIDATE`, `ID_SCAN` → `INFO_MEETINGS_VIEW` ; `POSITIONING_MANAGE` → `CANDIDATURES_VIEW`.
  - `AdmissionsVisibility::infoMeetings(Builder, User, string $permission = Permissions::INFO_MEETINGS_VIEW)` and `allowsInfoMeeting(...)` (same default change).
  - Info meeting page `can`: `{ manage: bool, validate: bool, id_scan: bool, send_tests: bool, delete: bool }` (replaces `can.update`).

Labels (exact):

| Droit | Libellé | Explication |
|---|---|---|
| `admissions.candidatures.update` | Créer et modifier les candidatures | Ouvrir une candidature, la modifier, changer l'étape, ses fichiers, le contrat d'alternance, les dispenses et créer le dossier. |
| `admissions.positioning.manage` | Envoyer et corriger les tests de positionnement | Envoyer le lien du test à un candidat ou à tous les présents d'une info collective, et noter les tests en ligne. |
| `admissions.info_meetings.view` | Consulter les infos collectives | Voir les infos collectives, leur tableau de bord, leurs inscrits et les fiches reçues. |
| `admissions.info_meetings.manage` | Organiser les infos collectives et inscrire | Créer et modifier une info collective, inscrire ou ajouter une personne, déplacer, envoyer convocations, invitations et relances, ouvrir le lien public. |
| `admissions.info_meetings.validate` | Valider les fiches reçues | Valider, corriger ou écarter les fiches remplies par les candidats ; la validation crée ou complète la personne et sa candidature. |
| `admissions.id_scan` | Scanner les pièces d'identité | Lire une pièce d'identité avec un téléphone pour remplir la fiche d'une personne à l'info collective. |

Guide sections: `admissions.positioning` → `[POSITIONING_MANAGE, CANDIDATURES_VIEW]` ; `admissions.info_meetings` (« Animer une info collective ») → `[INFO_MEETINGS_MANAGE, INFO_MEETINGS_VIEW]` ; new `admissions.info_meetings.read` « Consulter les infos collectives » `[INFO_MEETINGS_VIEW]`, `admissions.info_meetings.entries` « Valider les fiches reçues » `[INFO_MEETINGS_VALIDATE, INFO_MEETINGS_VIEW]`, `admissions.id_scan` « Scanner une pièce d'identité » `[ID_SCAN, INFO_MEETINGS_VIEW]`.

Rule § 8.1: `EntryReview::addByStaff()` and `EntryReview::validate()` / `validateAllWithoutSimilar()` must not call any check of `candidatures.update`; the only scope applied is the info meeting right on the meeting's DAS (already enforced by `authorizeOn`). `InfoMeetingRegistrations::check()` uses `INFO_MEETINGS_VIEW`.

- [ ] **Step 1: Write the failing tests** in `InfoMeetingRightsTest.php` (meeting factory/helpers as in `InfoMeetingScreensTest`):

```php
it('lets an assistant register without scanning', function () {
    $user = userWithPermissions(['admissions.info_meetings.view', 'admissions.info_meetings.manage']);
    // POST entries.store with a new person → 302, a candidature exists for her, registered to the meeting
    // POST id-scan.store → 403
});
it('scans an identity card with admissions.id_scan on a reachable meeting only', function () { /* 200 ; meeting of an unfollowed DAS with info_meetings.view on das → 404 */ });
it('validates received entries with the validate right only', function () { /* [view, validate]: entries.validate 302 ; entries.store 403 */ });
it('shows the info meetings without the candidatures', function () { /* [info_meetings.view]: index 200, /admissions/candidatures 403 */ });
it('applies the info meeting scope on the DAS of the meeting', function () { /* view all + manage das: edit of another DAS → 403 ; same DAS → 200 */ });
it('sends the test to every present candidate with the positioning right', function () { /* [info_meetings.view, positioning.manage]: follow-up.tests not 403 ; [info_meetings.view, info_meetings.manage]: 403 */ });
it('sends and grades a positioning test without candidatures.update', function () { /* [candidatures.view, positioning.manage]: positioning.send 302, online.grade 302 ; candidatures.update route 403 */ });
it('gives the info meeting page one flag per right', function () { /* Inertia can = {manage, validate, id_scan, send_tests, delete} for [view, manage] → [true,false,false,false,false] */ });
it('lists received entries in « À traiter » for the validate right', function () { /* TodoSources admissions.info_meeting_entries visible with [view, validate], not with [view, manage] */ });
```

- [ ] **Step 2: Run** `php artisan test --filter=InfoMeetingRightsTest` — FAIL (undefined right / 403).
- [ ] **Step 3: Implement** inventories A and B, labels, defaults, guide sections and pages, React flags (`can.update` → `can.manage` on the meeting page; entries component receives `canAdd`, `canValidate`, `canScan`; follow-up « Envoyer le test à tous » shown with `can.send_tests`).
- [ ] **Step 4: Run** `php artisan test --filter='InfoMeeting|EntryReview|IdScan|Positioning|OnlineReview|AdmissionsFoundation|ReviewFixes|DossierToCreate|CandidatureCreateCards|TodoSources|UserGuideCoverageTest|ScreenModulesTest'` then the vite lint/types/build — PASS (add `Infos collectives` to the Formations group order expectation).
- [ ] **Step 5: Commit** — `feat(admissions): separate rights for info meetings, identity scans and positioning tests`

---

### Task 4: Données sensibles : RQTH, besoins d'adaptation, compte rendu d'entretien, NIR

**Files:**
- Modify: `tms/app/Modules/Admissions/{Permissions.php,AdmissionsVisibility.php,AdmissionsServiceProvider.php}`, `Candidatures/{Candidature,CandidaturePresenter,CandidatureWriter,CandidatureController,CandidatureFileController}.php`, `Cerfa/CerfaSheet.php`, `InfoMeetings/{EntryReview,InfoMeetingPresenter}.php`, `CustomFields/CustomFieldValues.php` (call sites only)
- Modify: `tms/app/Modules/Marches/Region/{RegionAccess,RegionEntryForms}.php`, `tms/app/Modules/Marches/Http/RegionFormController.php`, `tms/resources/js/components/marches/region-entry-form-dialog.tsx`, `tms/resources/js/pages/admissions/candidatures/show.tsx`
- Create guide pages: `tms/resources/guide/candidats/{rqth,besoins-d-adaptation,compte-rendu-d-entretien}.md` ; rewrite `candidats/donnees-sensibles.md` for the NIR
- Test: `tms/tests/Feature/Admissions/SensitiveRightsTest.php` (new), update `InterviewReportPdfTest`, `AdmissionsFoundationTest`, `Sessions/GdprTest`, Marches region form tests (`grep -rl "sensitive" tms/tests/Feature/Marches`)

**Interfaces:**
- Produces: `Admissions\Permissions::RQTH_VIEW = 'admissions.rqth.view'`, `ADAPTATION_VIEW = 'admissions.adaptation.view'`, `INTERVIEW_REPORT_VIEW = 'admissions.interview_report.view'` (group `Données sensibles des candidats`, unscoped, require `CANDIDATURES_VIEW`; defaults = whoever has `SENSITIVE_VIEW`: administrator and Direction).
  - `Candidature::SENSITIVE_RIGHTS = ['rqth' => 'admissions.rqth.view', 'adaptation_needs' => 'admissions.adaptation.view', 'interview_report' => 'admissions.interview_report.view']` (replaces `SENSITIVE`).
  - `AdmissionsVisibility::nir(User $user): bool` (replaces `sensitive()`), `AdmissionsVisibility::field(User $user, string $field): bool` (a key of `SENSITIVE_RIGHTS`).
  - `RegionAccess::NIR = 'admissions.sensitive.view'`, `RegionAccess::BOE = 'admissions.rqth.view'`, `RegionAccess::nir(User): bool`, `RegionAccess::boe(User): bool` ; `RegionEntryForms::save(RegionEntryForm $form, array $data, User $by, bool $nir, bool $boe): RegionEntryForm` ; page `can = { update, nir, boe }`.
  - Candidature page `can`: `{ update, delete, rqth, adaptation, interview_report, nir, booklet, create_dossier }`.
- `admissions.sensitive.view` label (exact): « Voir le numéro de sécurité sociale (NIR) » — « Voir et saisir le NIR : fiche Région, « Votre situation » des infos collectives et fiche de la personne. »
- New labels (exact): `rqth.view` « Voir et saisir la RQTH » — « Reconnaissance de travailleur handicapé : fiche candidat, fiche Région (BOE) et Cerfa. » ; `adaptation.view` « Voir et saisir les besoins d'adaptation » — « Besoins d'adaptation notés sur la fiche candidat. » ; `interview_report.view` « Voir le compte rendu d'entretien » — « Lire et saisir le compte rendu d'entretien et ouvrir son PDF, qui reprend la RQTH et les besoins d'adaptation. »
- Interview PDF (ruling, see report): archived and served with `interview_report.view` only; it keeps its content.

- [ ] **Step 1: Write the failing tests** in `SensitiveRightsTest.php`:

```php
it('shows each sensitive field with its own right only', function () {
    // [candidatures.view, rqth.view] on show: props candidature has 'rqth', not 'adaptation_needs' nor 'interview_report'; can.rqth true, can.adaptation false
});
it('ignores a sensitive field written without its right', function () { /* PUT with adaptation_needs by [view, update, rqth.view] → adaptation_needs unchanged, rqth saved */ });
it('serves the interview report PDF with interview_report.view only', function () { /* files.show of kind interview: 404 for [view, rqth.view], 200 for [view, interview_report.view] */ });
it('prints the RQTH on the Cerfa sheet with rqth.view only', function () { /* 'Donnée sensible, réservé aux personnes autorisées' without */ });
it('splits NIR and BOE on the Région form', function () { /* can = {nir: false, boe: true} for rqth.view only; BOE saved, NIR ignored */ });
it('requires the four sensitive rights for the GDPR export of candidatures', function () { /* FicheLinks export rights */ });
```

- [ ] **Step 2: Run** `php artisan test --filter=SensitiveRightsTest` — FAIL.
- [ ] **Step 3: Implement** inventory C, labels, defaults, guide sections (`admissions.sensitive` → `[SENSITIVE_VIEW, CANDIDATURES_VIEW]` titled « Le numéro de sécurité sociale (NIR) » ; new `admissions.rqth`, `admissions.adaptation`, `admissions.interview_report`, each `[<right>, CANDIDATURES_VIEW]`), React flags.
- [ ] **Step 4: Run** `php artisan test --filter='SensitiveRightsTest|InterviewReportPdf|AdmissionsFoundation|Cerfa|Region|GdprTest|CustomFields|EntryReview|UserGuideCoverageTest|ScreenModulesTest'` and vite lint/types/build — PASS.
- [ ] **Step 5: Commit** — `feat(admissions): one right per sensitive data of the candidates`

---

### Task 5: Résultats des questionnaires à périmètre

**Files:**
- Modify: `tms/app/Modules/Questionnaires/{Permissions.php,QuestionnairesServiceProvider.php}`, `Results/{SurveyOverview,SurveyOverviewController}.php`
- Modify: `tms/app/Modules/Sessions/Public/Surveys.php`
- Test: `tms/tests/Feature/Questionnaires/ResultsScopeTest.php` (new)

**Interfaces:**
- Produces: `Surveys::sessionIdsInScope(User $user, string $permission): ?list<string>` — `null` for `all`, otherwise the ids of `SessionsVisibility::scoped(TrainingSession::query(), $user, Scopes::of($user, $permission))` (own: responsible or creator ; das: followed DAS ; trainer: sessions holding one of his séances ; none: `[]`).
- `SurveyOverview::rows(array $filters = [], ?array $sessionIds = null): array` — `null` = every session (Qualiopi `SurveyMeasures` unchanged).
- Questionnaires `registerModule(..., scoped: [Permissions::VIEW], extraScopes: [Permissions::VIEW => [AccessScope::Trainer]], screen: ScreenModule::Qualite)` ; no default scope (existing roles: `all`).
- Label explanation of `questionnaires.view` (exact): « Voir les résultats de satisfaction des sessions et les exporter. « Ses fiches » : les sessions dont il est responsable ou qu'il a créées ; « Ses DAS » : celles de ses DAS ; « Ses séances » : celles où il est formateur. »
- Guide: `questionnaires.results` keeps `[VIEW]` with `scopes: null` (covers the four scopes).

- [ ] **Step 1: Write the failing tests:**

```php
it('offers four scopes on the questionnaires results', function () {
    expect(Permissions::scopesFor('questionnaires.view'))->toBe([AccessScope::Own, AccessScope::Das, AccessScope::All, AccessScope::Trainer]);
});
it('limits the results and their export to the DAS of the user', function () { /* two sessions in two DAS, campaign each; role scope das following DAS A: rows only session A, CSV one line */ });
it('limits the results to the sessions of the trainer', function () { /* scope trainer: only the session holding his séance */ });
it('keeps the Qualiopi measures on the whole organisme', function () { /* SurveyOverview::rows() without ids = both sessions */ });
it('keeps a trainer trainer-only with the questionnaires on his séances', function () { /* Formateur + questionnaires.view trainer → Scopes::trainerOnly true */ });
it('still requires « Tout » for the GDPR export', function () { /* questionnaires.view on das → export of a person refuses the questionnaires part */ });
```

- [ ] **Step 2: Run** `php artisan test --filter=ResultsScopeTest` — FAIL.
- [ ] **Step 3: Implement** the scope declaration, `sessionIdsInScope`, the filter in the controller (rows and `training_options`), data dictionary note deferred to task 10.
- [ ] **Step 4: Run** `php artisan test --filter='ResultsScopeTest|Questionnaires|ScopesTest|UserGuideCoverageTest|ModuleBoundariesArchTest'` — PASS.
- [ ] **Step 5: Commit** — `feat(questionnaires): scope the results by organisme, DAS, own sessions or séances`

---

### Task 6: Migration — accorder les nouveaux droits, retirer `settings.manage`

**Files:**
- Create: `tms/database/migrations/2027_02_23_000005_split_roles_rights.php`
- Modify: `tms/app/Modules/Core/Access/Permissions.php` (drop `SETTINGS_MANAGE` and `CORE_GROUPS['Paramètres']` entry), `BackupsPermissionMigrationTest.php` (creates `settings.manage` before use)
- Test: `tms/tests/Feature/Core/Access/RightsSplitMigrationTest.php` (new)

**Interfaces:**
- Grants (literal names, copied per tenant from `role_has_permissions` **and** `model_has_permissions`; scope row copied from the old right when the new one is scoped):

| Nouveau droit | Depuis | Périmètre recopié |
|---|---|---|
| `admissions.info_meetings.view` | `admissions.candidatures.view` | oui |
| `admissions.info_meetings.manage`, `admissions.info_meetings.validate`, `admissions.positioning.manage` | `admissions.candidatures.update` | oui |
| `admissions.id_scan` | `admissions.candidatures.update` | non |
| `admissions.rqth.view`, `admissions.adaptation.view`, `admissions.interview_report.view` | `admissions.sensitive.view` | non |
| `settings.security`, `settings.mail_templates`, `settings.document_texts`, `settings.automation`, `settings.custom_fields`, `settings.gdpr`, `settings.sandbox`, `crm.settings`, `sessions.settings`, `admissions.settings`, `finance.settings`, `marches.settings` | `settings.manage` | non |

- Every new name inserted into `role_permission_defaults_applied` for every role name of the tenant (as the precedent). Then `settings.manage` retired: rows deleted from `role_has_permissions`, `model_has_permissions`, `role_permission_scopes`, `role_permission_defaults_applied`, then `permissions`. Per-tenant spatie cache forgotten (`forgetTenantCache`, as the precedent).
- `down()`: recreate `settings.manage`, grant it to every role / user holding `settings.security`, delete the 20 new names (rows then permissions).
- Structure: reuse the precedent's `eachTenant()` and `forgetTenantCache()`; a private `copy(string $old, string $new, bool $scoped, string $tenantId)`.

- [ ] **Step 1: Write the failing tests** in `RightsSplitMigrationTest.php` (`function splitRightsMigration(): object { return require database_path('migrations/2027_02_23_000005_split_roles_rights.php'); }`):

```php
it('copies the scope of the old right onto every new right, custom roles included', function () {
    inTenant(); splitRightsMigration()->down();
    $custom = app(RoleCatalogue::class)->create('Accueil', false);
    $custom->givePermissionTo(['admissions.candidatures.view', 'admissions.candidatures.update']);
    // scope rows: view → das, update → own
    splitRightsMigration()->up();
    // custom has info_meetings.view (das), info_meetings.manage / validate / positioning.manage (own), id_scan (no scope row)
});
it('follows the old right granted directly to a user', function () { /* model_has_permissions settings.manage → settings.security direct */ });
it('records the new rights as offered for every role', function () { /* count rows per new name === RoleModel::count() ; PermissionSync::run() grants nothing new to a role whose old right was removed */ });
it('retires settings.manage', function () { /* Permission where name settings.manage → 0 ; Permissions::all() lacks it */ });
it('runs twice without change', function () { /* up() again → no duplicate */ });

dataset('screens', [
    ['GET', '/admin/security', 'settings.manage'], ['GET', '/admin/mail-templates', 'settings.manage'],
    ['GET', '/admin/document-texts', 'settings.manage'], ['GET', '/admin/automation', 'settings.manage'],
    ['GET', '/admin/custom-fields', 'settings.manage'], ['GET', '/admin/crm-settings', 'settings.manage'],
    ['GET', '/admin/abandon-rule', 'settings.manage'], ['GET', '/admin/livret-apprentissage', 'settings.manage'],
    ['GET', '/finance/settings', 'settings.manage'], ['GET', '/admin/marches-settings', 'settings.manage'],
    ['GET', '/admissions/infos-collectives', 'admissions.candidatures.view'],
    ['GET', '/admissions/infos-collectives/create', 'admissions.candidatures.update'],
    ['GET', '/admissions/infos-collectives/{meeting}/edit', 'admissions.candidatures.update'],
    ['POST', '/admissions/infos-collectives/{meeting}/id-scan', 'admissions.candidatures.update'],
    ['GET', '/qualite/questionnaires', 'questionnaires.view'],
]);

it('keeps every screen of each role reachable exactly as before', function (string $method, string $url, string $old) {
    inTenant(); splitRightsMigration()->down();
    // roles: each Role::cases() system role (users made with userWithRole($role, twoFactor: true)) + custom 'Accueil' [candidatures.view das, candidatures.update own, settings.manage]
    // $before[role] = whether the role holds $old, read before up()
    splitRightsMigration()->up(); app(PermissionRegistrar::class)->forgetCachedPermissions();
    // for each role: response status is < 400 iff $before[role] (403/404 otherwise)
})->with('screens');
```

- [ ] **Step 2: Run** `php artisan test --filter=RightsSplitMigrationTest` — FAIL (file absent).
- [ ] **Step 3: Implement** the migration and drop `settings.manage` from the catalogue (the « names settings.manage nowhere » test of task 2 now expects no file at all).
- [ ] **Step 4: Run** `docker compose exec app php artisan migrate --database=pgsql_owner` on the worktree stack, then `php artisan test --filter='RightsSplitMigrationTest|BackupsPermissionMigrationTest|PermissionSyncTest|SettingsRightsTest|AccessTest|RolesTest'` — PASS.
- [ ] **Step 5: Commit** — `feat(access): grant the split rights to every role holding the former ones and retire settings.manage`

---

### Task 7: Règle de dépendance et activation en masse d'un module (serveur)

**Files:**
- Modify: `tms/app/Modules/Core/Access/RoleMatrix.php`, `RoleController.php`, `tms/routes/roles.php`
- Test: `tms/tests/Feature/Core/Access/RoleModulesTest.php` (new), update `RoleScreenTest.php`, `CustomRolesTest.php`

**Interfaces:**
- Consumes: `Permissions::requires()`, `dependents()`, `groupsOf()`, `screenModule()`, `ScreenModule` (task 1).
- Produces:
  - `RoleMatrix::set(RoleModel $model, string $permission, bool $granted): list<string>` — every permission actually changed. Granting also grants `requires($permission)` when missing (same rule as a single grant: system role default scope, otherwise none = all) ; revoking also revokes every held `dependents($permission)`. One audit line per changed permission (existing actions). Guard unchanged (LOCKED, editable).
  - `RoleMatrix::setModule(RoleModel $model, ScreenModule $module, bool $enabled): list<string>` — enable: grant every permission of the module not held and not `LOCKED` ; scope = `PermissionSync::writeDefaultScopes` for a system role, `das` row for every scoped permission of a custom role ; permissions already held keep their scope. Disable: revoke every held, non-`LOCKED` permission of the module and delete their scope rows. One transaction ; one audit line `roles.module_enabled` / `roles.module_disabled` with `['role', 'role_label', 'module' => $module->value, 'permissions' => $changed]` ; nothing when `$changed === []`. Admin role → `AccessDeniedHttpException`.
  - Route `POST admin/roles/{role}/modules/{module}` → `RoleController::module(Request $request, string $role, string $module)`, name `admin.roles.module`, `whereIn('module', ['crm', 'formations', 'finances', 'qualite', 'admin'])`, under `throttle:roles-write` ; body `enabled` (required boolean, message « Indiquez si le module est activé. »).
  - `RoleController::index` props: `modules: list<{ key: string, label: string, groups: list<{ label: string, permissions: PermissionRow[] }> }>` in `ScreenModule::cases()` order, replacing `groups` ; `PermissionRow` gains `requires: string | null`. `roles` unchanged.
- Status messages (exact):
  - grant with prerequisite: `Droit « {label} » accordé au rôle {role}, avec « {prérequis} ».`
  - revoke with dependents: `Droit « {label} » retiré au rôle {role}, ainsi que {n} droit(s) qui en dépendent.`
  - module: `Module {Module} activé pour le rôle {role} : {n} droit(s) accordé(s).` / `Module {Module} désactivé pour le rôle {role} : {n} droit(s) retiré(s).` / `Aucune modification.`

- [ ] **Step 1: Write the failing tests** in `RoleModulesTest.php`:

```php
it('grants the prerequisite with a right', function () { /* custom role: set(id_scan, true) → holds admissions.info_meetings.view ; returns both */ });
it('revokes the dependents with their prerequisite', function () { /* revoke info_meetings.view → manage, validate, id_scan gone */ });
it('enables a whole module with the default scopes of a system role', function () { /* ResponsableDas: setModule(Formations,false) then true → every Formations right ; candidatures.view scope das */ });
it('enables a module on a custom role with « Ses DAS »', function () { /* every scoped right of the module has a das row */ });
it('keeps the scope of a right already granted', function () { /* custom with crm.quotes.view own → enable CRM → still own */ });
it('disables one module only', function () { /* Formateur: disable CRM → no crm.activities.*, still sessions.seances.view */ });
it('never moves a locked right', function () { /* custom: enable Admin → no users.manage, roles.manage, connectors.manage ; disable Admin on a role holding none of them → no error */ });
it('refuses the administrator role and an unknown module over HTTP', function () { /* admin role → 403 ; module 'compta' → 404 */ });
it('switches a module over HTTP with a French status and one audit line', function () {
    // POST admin.roles.module {enabled: true} as admin(twoFactor: true) → session status starts with 'Module Formations activé pour le rôle Accueil : '
    // AuditLog where action roles.module_enabled → 1
});
```

In `RoleScreenTest`: `it('gives the screen the five modules in order, each right with its prerequisite')` — `modules.*.key` = `['crm', 'formations', 'finances', 'qualite', 'admin']`, the `admissions.id_scan` row has `requires = 'admissions.info_meetings.view'`.

- [ ] **Step 2: Run** `php artisan test --filter='RoleModulesTest|RoleScreenTest'` — FAIL.
- [ ] **Step 3: Implement** `set()` dependencies, `setModule()`, the route, `module()` action, `index` props.
- [ ] **Step 4: Run** `php artisan test --filter='RoleModulesTest|RoleScreenTest|CustomRolesTest|RolesTest|ScopesTest'` — PASS.
- [ ] **Step 5: Commit** — `feat(roles): prerequisites and module switch on the roles matrix`

---

### Task 8: Écran « Rôles et droits » : un rôle à la fois (DESIGN.md)

**Files:**
- Create: `tms/resources/js/components/ui/switch.tsx` (shadcn Switch over `@radix-ui/react-switch`, added to `tms/package.json` / `package-lock.json` by `docker compose run --rm vite npm install @radix-ui/react-switch@^1.1.3`)
- Create: `tms/resources/js/components/admin/roles/new-role-dialog.tsx` (moved from the page, unchanged behaviour), `role-list.tsx`, `role-header.tsx`, `role-modules.tsx`
- Modify: `tms/resources/js/pages/admin/roles/index.tsx` (rewritten)
- Modify: `tms/tests/e2e/roles.spec.ts`
- Test: e2e `roles.spec.ts` ; vite lint/types/build

**Interfaces:**
- Consumes: props `roles`, `modules`, `scopeOptions`, `status` (task 7) ; routes `admin.roles.update`, `admin.roles.module`, `admin.roles.modify`, `admin.roles.reset`, `admin.roles.destroy`, `admin.roles.store`.
- Produces: `Switch` (`checked`, `onCheckedChange`, `disabled`, `aria-label`) ; tokens only: track `data-[state=checked]:bg-primary data-[state=unchecked]:bg-input`, thumb `bg-background`, focus ring `ring-ring`.

Layout (mirror `pages/admin/references/index.tsx`):
- Left list: one button per role ; selected `bg-muted text-primary font-semibold`, others `text-foreground hover:bg-muted` ; under the name, `text-xs text-muted-foreground` = labels of active modules joined by « · » (« Aucun module » when none) ; « + Nouveau rôle » at the bottom (opens `NewRoleDialog`). Selected role from `?role=<id>` (`history.replaceState`, as `?liste=`), default first role, kept after each save (`preserveState`, `preserveScroll`).
- Right header: role label (`text-lg font-semibold`), « n utilisateur(s) », 2FA `Switch` labelled « Double authentification obligatoire » (disabled when `locked_2fa`), `two_factor_warning` in `text-destructive`, menu « Actions du rôle {label} » (Renommer / Revenir aux droits par défaut / Supprimer, as today). Administrator: panel read-only with the note « Le rôle Administrateur a tous les droits et ne se modifie pas. »
- Module row: `Switch` (aria-label `Module {label} - {role}`), module name `font-semibold`, counter « {n} droit(s) sur {m} » (`text-sm text-muted-foreground`), chevron. One module open at a time ; default the first active (else CRM). Turning off opens a confirmation dialog: title « Désactiver le module {label} ? », text « Retirer les {n} droits du module {label} au rôle {role} ? », buttons « Annuler » / « Retirer » (`variant="destructive"`). Turning on posts at once.
- Permission row (inside the open module, under its group title `text-sm font-semibold`): `Checkbox` labelled with the right, explanation `text-sm text-muted-foreground` under it, scope `Select` on the right when `scoped` (options `scope_options`, disabled while unchecked), « Modifié » badge when a system role differs from `defaults` / `default_scopes`, `warning` in `text-destructive`, lock icon and disabled checkbox when `locked`. Client mirrors § 8.2 for display only (the server is the authority and returns the new props).
- No `font-medium`, no `uppercase`/`tracking-*`, no raw colours.

- [ ] **Step 1: Write the failing e2e** in `roles.spec.ts` (replace the matrix steps):

```ts
test('roles and rights: one role at a time, a right granted with its prerequisite, then back to the defaults', async ({ browser }) => {
    // open /admin/roles, click 'Assistant' in the list → URL has ?role=
    // open module 'Formations', uncheck 'Consulter les infos collectives' → 'Scanner les pièces d'identité' unchecked too
    // check 'Scanner les pièces d'identité' → 'Consulter les infos collectives' checked, 'Modifié' visible
    // switch off module 'Finances' → dialog 'Désactiver le module Finances ?' → 'Retirer' → counter hidden / switch unchecked
    // 'Actions du rôle Assistant' → 'Revenir aux droits par défaut' → no 'Modifié'
});
// custom role test: '0 utilisateur' read in the right header after selecting 'Formateur externe'; « Ses fiches » chosen on 'Consulter les opportunités' in module CRM
```

- [ ] **Step 2: Run** `npm run e2e -- roles.spec.ts` (host, see `tms/docs/install.md`) — FAIL (no role list).
- [ ] **Step 3: Implement** the Switch, components and page.
- [ ] **Step 4: Run** `docker compose run --rm vite sh -c "npm run lint && npm run types && npm run build"`, `npm run e2e -- roles.spec.ts`, then `grep -nE "font-medium|uppercase|tracking-" tms/resources/js/pages/admin/roles/index.tsx tms/resources/js/components/admin/roles/*.tsx tms/resources/js/components/ui/switch.tsx` → no output. Open http://localhost:8080/admin/roles on the dev stack (`docker compose up -d`) and check the layout against § 7.
- [ ] **Step 5: Commit** — `feat(roles): one role at a time, five modules with a switch and fine rights`

---

### Task 9: Barre latérale rangée selon les 5 modules

**Files:**
- Modify: `tms/resources/js/components/app-sidebar.tsx`
- Test: `tms/tests/Arch/SidebarModulesTest.php` (new)

**Interfaces:**
- Consumes: `Permissions::screenModule()` (task 1), the new rights (tasks 2-5).
- Sections → arrays: `commercialNavItems` = CRM ; `trainingNavItems` = Formations ; `financeNavItems` = Finances ; `qualityNavItems` = Qualité ; `adminNavItems` = Admin.
- Moves (§ 8.7): `Catalogue` → Formation (first) ; new `Infos collectives` (`/admissions/infos-collectives`, icon `Presentation`, `admissions.info_meetings.view`) after `Candidats` ; `Réglages du CRM` (`crm.settings`) → Commercial (last) ; `Réglages de facturation` (`finance.settings`) and `Réglages des marchés publics` (`marches.settings`) → Finance (last) ; `Règle d'abandon et suivi` (`sessions.settings`), `Livret d'apprentissage` (`admissions.settings`), `Salles et fermetures` (`sessions.rooms.manage`), `Formateurs à valider` (`sessions.trainers.approve`) → Formation ; `Modèles de questionnaires` (`questionnaires.manage`) → Qualité. Admin keeps: organisme (Sociétés, Utilisateurs, Rôles et droits, Documentation, Corbeille), réglages (Référentiels, Champs personnalisés `settings.custom_fields`, Automatismes `settings.automation`), modèles (Modèles d'e-mails `settings.mail_templates`, Modèles de documents `settings.document_texts`), technique (Connecteurs, Sécurité `settings.security`, Sauvegardes, Journal d'audit, Bac à sable `settings.sandbox`).
- Trainer-only menu: also shows `Résultats des questionnaires` when held.

- [ ] **Step 1: Write the failing test** `SidebarModulesTest.php`: parse `resources/js/components/app-sidebar.tsx`, split by the five `const …NavItems` declarations, collect `permission: '…'` per array.

```php
it('files each sidebar entry in the section of its module', function () {
    $expected = ['commercialNavItems' => ScreenModule::Crm, 'trainingNavItems' => ScreenModule::Formations, 'financeNavItems' => ScreenModule::Finances, 'qualityNavItems' => ScreenModule::Qualite, 'adminNavItems' => ScreenModule::Admin];
    foreach (sidebarPermissions() as $array => $permissions) {
        foreach ($permissions as $p) {
            expect(Permissions::screenModule($p))->toBe($expected[$array], "{$array}: {$p}");
        }
    }
});
it('guards every sidebar entry by a right of the catalogue', function () { /* each permission ∈ Permissions::all() ; 'settings.manage' absent */ });
it('shows the info meetings in « Formation »', function () { /* trainingNavItems contains admissions.info_meetings.view */ });
```

- [ ] **Step 2: Run** `php artisan test --filter=SidebarModulesTest` — FAIL (`catalogue.view` in commercialNavItems, settings entries in admin).
- [ ] **Step 3: Implement** the moves and the trainer-only entry.
- [ ] **Step 4: Run** `php artisan test --filter=SidebarModulesTest` and vite lint/types/build — PASS ; `npm run e2e -- zz-smoke.spec.ts` stays green.
- [ ] **Step 5: Commit** — `feat(sidebar): one section per module, each entry under its module`

---

### Task 10: Documentation, dictionnaire, guide et CHANGELOG

**Files:**
- Modify: `tms/docs/admin.md` (table § 0 `settings.manage` lines → new rights ; § 10 « Rôles et droits » : matrix by module, `L'écran « Rôles et droits »` rewritten for § 7 (list, modules, switch, dependencies, confirmation) ; « Mise à jour : droits rangés par module » paragraph (the version number is set at release time by `tms-release`): rights granted automatically, `settings.manage` retired ; § 19 Admissions rights paragraph ; § 22 questionnaires scope ; § 8, 11, 15, 18, 21, 23, 25, 28 where they name `settings.manage`)
- Modify: `tms/docs/data-dictionary.md` (permissions paragraph l. 973: new rights, `trainer` also accepted for `questionnaires.view`)
- Modify: `tms/docs/{admissions,questionnaires,finance,marches,crm,sessions}.md` where they name the old rights (`grep -n "settings.manage\|candidatures.update\|sensitive.view" tms/docs/*.md`)
- Modify: `tms/resources/guide/administration/roles-et-droits.md` (new screen, no technical right names) ; `tms/tests/e2e/guide/captures.spec.ts` unchanged (capture `administration-roles` regenerated by `npm run guide:captures`)
- Modify: `tms/CHANGELOG.md` under `## [Non publié]`
- Test: `UserGuideCoverageTest` (no right names in the guide, every capture found)

- [ ] **Step 1: Write the failing check**: `grep -rn "settings\.manage" tms/docs tms/resources/guide` must return nothing (today it does).
- [ ] **Step 2: Run** the grep — lines found (FAIL).
- [ ] **Step 3: Write** the docs. CHANGELOG entries (exact headings `### Ajouté` / `### Modifié`):
  - Ajouté : « Rôles et droits : nouvel écran, un rôle à la fois ; les droits sont rangés en cinq modules (CRM, Formations, Finances, Qualité, Admin), chacun avec un interrupteur qui accorde ou retire tous ses droits d'un coup, et les cases fines dessous. Cocher un droit coche aussi le droit « Consulter » dont il dépend. »
  - Ajouté : « Droits plus fins pour les candidats : consulter les infos collectives, organiser et inscrire, valider les fiches reçues, scanner les pièces d'identité, envoyer et corriger les tests de positionnement ; RQTH, besoins d'adaptation, compte rendu d'entretien et NIR ont chacun leur droit. »
  - Ajouté : « Résultats des questionnaires : périmètre Tout l'organisme, Ses DAS, Ses fiches ou Ses séances. »
  - Modifié : « « Gérer les paramètres » est remplacé par un droit par écran (sécurité, modèles d'e-mails, modèles de documents, automatismes, champs personnalisés, conservation RGPD, bac à sable, réglages du CRM, des formations, de la facturation et des marchés). La mise à jour accorde chaque nouveau droit aux rôles qui avaient l'ancien, avec le même périmètre : aucun accès ne change. »
  - Modifié : « Barre latérale : chaque entrée est rangée dans la section de son module (Catalogue et réglages des formations sous Formation, réglages du CRM sous Commercial, réglages de facturation et des marchés sous Finance, modèles de questionnaires sous Qualité). »
- [ ] **Step 4: Run** the grep (no output) and `php artisan test --filter=UserGuideCoverageTest` — PASS.
- [ ] **Step 5: Commit** — `docs: module-based roles and rights, split rights and sidebar`

---

## Self-review (fait)

- **Couverture du spec** : § 2 objectifs 1-4 → tâches 8, 1, 7-8, 2-5 ; § 3 verrous → tâche 7 ; § 5 candidats → tâches 3-4, questionnaires → 5, paramètres → 2 ; § 6 → 1 ; § 7 → 8 ; § 8.1 → 3 ; § 8.2 → 1 (déclaration), 7 (serveur), 8 (miroir client) ; § 8.3 → 7-8 ; § 8.4 → 5 ; § 8.5 → 4 ; § 8.6 → 2 ; § 8.7 → 9-10 ; § 8.8 → 8 ; § 9 inventaire → tableaux A-E, route en masse → 7, docs → 10, contrôle avant/après → 6.
- **Noms** : constantes et méthodes identiques d'une tâche à l'autre (`INFO_MEETINGS_VIEW`, `AdmissionsVisibility::nir/field`, `RoleMatrix::setModule`, `Surveys::sessionIdsInScope`, `Permissions::groupsOf/requires/dependents/screenModule`).
- **Ordre** : la migration (6) vient après tous les droits qu'elle accorde (2-5) ; l'écran (8) après les props (7) ; la barre latérale (9) après tous les droits.
