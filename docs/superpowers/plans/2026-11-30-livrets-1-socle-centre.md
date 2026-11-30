# Livrets de suivi — étape 1 : socle et livret centre — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** un livret de suivi par parcours (dossier × personne), dont la partie **centre** (pages mensuelles avec observations et visa du formateur, colonne centre de la grille) est ouverte à tout apprenant d'une formation cochée « Livret de suivi », et sert aussi aux alternants (reprise de leurs pages centre).

**Architecture :** socle `Sessions/Booklets/` (Sessions possède inscriptions, séances et périodes) ; Catalogue expose le drapeau de formation ; Admissions lit et écrit la partie centre de l'alternance par le service public `Sessions\Public\FollowUpBooklets`, jamais par les tables. Reprise des pages et évaluations centre existantes par une commande idempotente.

**Tech Stack :** Laravel 12 / PHP 8.4, PostgreSQL 17 (RLS), Inertia + React 19, Pest.

**Spec :** `docs/superpowers/specs/2026-11-30-livrets-centre-entreprise-stage-design.md` (§ 5, § 6, § 7, § 9, § 10, § 11 bis ; étape 1 du § 11). Étapes 2 (stage), 3 (bascule entreprise) et 4 (« Mes apprenants ») : plans suivants.

## Global Constraints

- Branche `claude/livrets` (worktree `.claude/worktrees/livrets`), partie de `origin/main` ; tests de worktree : skill `tms-worktree-tests` ; nouvelle table : skill `tms-new-table` (tenant, RLS, `BelongsToTenant`, `Auditable`, dictionnaire, `ModuleBoundariesArchTest`). Ne pas toucher `tms/VERSION`.
- Frontières : Sessions n'importe jamais Admissions ; Admissions n'atteint le socle que par `Sessions\Public\FollowUpBooklets` ; Sessions lit le catalogue par `Trainings` / `TrainingData` ; aucune clé de props ou de tableau nommée comme une table d'un autre module (`activities`, `trainings`, `people`…).
- Ancrage : (`dossier_id`, `person_id`) ; partie centre unique par (dossier, personne, mois). Jamais d'effacement d'une page saisie ; une page saisie reste visible même si la formation est décochée.
- Données personnelles : `observations` (et plus tard `entries`) dans `$auditPersonal` ; effacées par l'anonymisation.
- Droit `sessions.booklets.manage` à périmètre (`own` = responsable ou créateur du dossier, `das` = DAS de la session, `trainer` = sessions où il a une séance) ; la migration des droits l'accorde à chaque rôle qui a `admissions.booklet.manage`, avec le même périmètre.
- Interface en français, DESIGN.md (un seul bleu, tokens, pas d'ombre). Requêtes bornées (`tms-query-budget`) sur la liste.

## Review Focus

1. **Alternant sur deux sessions d'un même dossier** : une seule page centre par mois, minutes centre des deux sessions additionnées — test tâche 3.
2. **Formation décochée après saisie** : la page visée reste listée et lisible, aucun mois nouveau n'apparaît — test tâche 3.
3. **Reprise lancée deux fois** : aucun doublon, aucune observation écrasée par une plus ancienne — test tâche 6.
4. **Candidature d'alternance sans dossier** au moment de la reprise : ses pages centre restent dans `booklet_months`, la commande la signale, rien n'est perdu — test tâche 6.
5. **Formateur « Ses séances »** : ne voit que les parcours des sessions où il a une séance, ne peut pas viser ailleurs (404) — test tâche 4.

---

### Task 1 : case « Livret de suivi » sur la formation

**Files :** migration `trainings.follow_up_booklet boolean default false` ; `Catalogue` (modèle, `TrainingData::$followUpBooklet`, formulaire `resources/js/pages/catalogue/form.tsx` ou équivalent, validation, export) ; test `tests/Feature/Catalogue/TrainingFollowUpBookletTest.php`.

**Interfaces — Produces :** `TrainingData->followUpBooklet: bool` (lu par `Trainings::find` / `findMany`).

- [ ] Test : une formation enregistrée avec la case cochée la relit cochée ; défaut décoché ; journalisé dans l'historique de la formation.
- [ ] RED, puis migration (`pgsql_owner`), modèle, validation, case « Livret de suivi (centre) » avec l'aide « Ouvre un livret de suivi pour tous les inscrits de cette formation ».
- [ ] GREEN (`--filter=Catalogue`), commit `feat(catalogue): follow-up booklet switch on a training`.

### Task 2 : tables du socle

**Files :** migration `create_follow_up_booklet_tables` ; modèles `Sessions\Booklets\FollowUpPage`, `FollowUpEvaluation` ; `tms/docs/data-dictionary.md` ; `ModuleBoundariesArchTest` (`SESSIONS_BOOKLET_TABLES` interdites hors Sessions).

**Interfaces — Produces :**
- `follow_up_pages` : `id`, `tenant_id`, `dossier_id` (FK, cascade), `person_id` (uuid, sans FK : CRM), `part` (`centre`|`company`|`placement`, CHECK), `month` (date, 1er du mois, nul pour `placement`), `placement_period_id` (uuid nul, sans FK cascade : garde-fou applicatif), `entries` jsonb, `observations` jsonb, colonnes `trainee_` et `tutor_` (`signed_at`, `signature_path`, `signer_name`, `paper`, `ip`, `agent`, `link_id`) comme `booklet_months`, `visa_by`, `visa_at`, `created_by`, `updated_by`, timestamps ; index uniques partiels (`dossier_id`, `person_id`, `part`, `month`) where `month is not null`, (`placement_period_id`, `dossier_id`, `person_id`) where `part = 'placement'`.
- `follow_up_evaluations` : `dossier_id`, `person_id`, `skill_key` (64), `side` (`centre`|`company`|`placement`), `placement_period_id` nul, `level` (`A`|`ECA`|`NA`), `updated_by` ; unique (`dossier_id`, `person_id`, `skill_key`, `side`, coalesce(`placement_period_id`)).
- Constantes `FollowUpPage::PARTS`, `CENTRE`, `COMPANY`, `PLACEMENT` ; `MORPH_ALIAS` `follow_up_page`, `follow_up_evaluation` (`MorphAliases::register`).

- [ ] Test d'architecture (tenant, RLS, `BelongsToTenant`) vert par le test existant ; test d'unicité (deux pages centre même mois → violation).
- [ ] Migration, modèles, dictionnaire ; GREEN ; commit `feat(sessions): follow-up booklet tables`.

### Task 3 : profil et pages centre

**Files :** `Sessions/Booklets/BookletProfile.php`, `CentrePages.php` ; test `tests/Feature/Sessions/Booklets/CentrePagesTest.php`.

**Interfaces — Produces :**
- `BookletProfile::of(string $dossierId, string $personId): array{centre: bool, company: bool, placement: bool}` — étape 1 : `centre` = une inscription vivante (inscrit/confirmé, ou abandon avec pages) de cette personne dans ce dossier dont la formation de la session a `followUpBooklet` ; `company` = `Paperwork::alternance($dossierId) !== null` ; `placement` = faux (étape 2).
- `CentrePages::months(string $dossierId, string $personId, bool $whole = false): list<array{month, label, minutes, page: array{observations, visa: ?array{by, at}}}>` : mois où il a des séances (somme des minutes de `IndividualPlanning::seancesOf` sur ses inscriptions vivantes du dossier), plus les mois qui ont une page saisie ; jusqu'au mois de Paris en cours (tout en PDF) ; plus récent d'abord à l'écran.
- `CentrePages::saveObservations(string $dossierId, string $personId, string $month, array $weeks, User $by): void`, `visa(...)`, `unvisa(...)` : règles actuelles de `BookletMonths` (semaines `w1…w45`, visa fige, retrait du visa rouvre ; mois hors liste → 422).

- [ ] Tests : séances sur deux sessions d'un même dossier → une page par mois, minutes additionnées ; formation décochée avec une page visée → mois toujours listé, aucun nouveau mois ; visa fige (observations refusées, 409) ; un mois futur refusé.
- [ ] RED, implémentation (reprendre `BookletMonths::weeks`, `cleanWeeks`, `label`), GREEN, commit `feat(sessions): centre pages of the follow-up booklet`.

### Task 4 : droit, accès et grille centre

**Files :** `Sessions\Permissions` (`BOOKLETS_MANAGE`, libellé « Suivre les livrets », groupe « Livrets », scoped + Trainer), migration de droits (copie des rôles et périmètres de `admissions.booklet.manage`), `Sessions/Booklets/BookletAccess.php`, `FollowUpGrid.php` ; tests `BookletAccessTest`, `FollowUpGridTest`.

**Interfaces — Produces :**
- `Sessions\Booklets\BookletAccess::parcours(User $user): Builder` (inscriptions vivantes dont le profil a au moins une partie, groupées par dossier × personne, selon le périmètre) ; `allows(User, string $dossierId, string $personId): bool`.
- `FollowUpGrid::tree(string $dossierId, string $personId, array $sides): array{types, orphans}` (grille de la formation de sa session la plus récente du dossier, `Trainings::competences`) ; `set(..., string $key, string $side, ?string $level, ?User $by)`. Clé de props `types`, jamais `activities`.

- [ ] Tests : `own` (responsable du dossier), `das` (DAS de la session), `trainer` (séance dans une session du dossier) ; refus 404 hors périmètre ; grille centre écrite et relue ; savoir-faire inconnu 422.
- [ ] RED, implémentation, `PermissionSync` (`tms:permissions:sync`) vérifié, GREEN, commit `feat(sessions): follow-up booklet right, access and centre grid`.

### Task 5 : écrans « Livrets »

**Files :** `Sessions/Booklets/FollowUpBookletController.php`, routes `sessions.booklets.*` (`/livrets`, `/livrets/{dossier}/{person}`, observations / visa / grille), pages `resources/js/pages/sessions/booklets/index.tsx`, `show.tsx` ; menu Formation › **Livrets** (remplace « Livrets d'apprentissage », qui reste accessible depuis la carte Alternance) ; test `FollowUpBookletPagesTest`.

- [ ] Tests Inertia : liste (apprenant, formation, parties actives, pages centre non visées des mois finis), requêtes bornées ; fiche : onglets **Centre** et **Grille** (colonne centre ; colonne entreprise en lecture si alternant) ; un lecteur sans droit → 404.
- [ ] Écrans : mêmes composants que le livret actuel (semaine par semaine, Viser / Retirer le visa) ; pour un alternant, bouton « Livret d'apprentissage » vers l'écran existant (partie entreprise).
- [ ] GREEN, lint/types, commit `feat(sessions): follow-up booklets screens`.

### Task 6 : reprise des pages centre des alternants et bascule d'Admissions

**Files :** commande `Sessions\Booklets\MigrateCentrePages` (`tms:booklets:migrate`, appelée par `ops/migrate.sh`, `ForEachTenant`) ; `Sessions\Public\FollowUpBooklets` (`centreMonths`, `saveCentreObservations`, `centreVisa`, `centreUnvisa`, `grid`, `setGrid` pour `side = centre`) ; Admissions : `BookletMonths` (partie centre lue et écrite par le service), `BookletGrid` (côté centre par le service), `BookletPdf`, `BookletMeasures`, `AdmissionsTodo::unvisaed` ; test `MigrateCentrePagesTest`, tests existants du livret.

**Interfaces — Consumes :** `CentrePages`, `FollowUpGrid` (tâches 3 et 4).

- [ ] Tests : `booklet_months` `place = centre` → `follow_up_pages` (`part = centre`, dossier de la candidature, personne de la candidature, observations, visa) ; `booklet_evaluations` `side = centre` → `follow_up_evaluations` ; deux lancements → aucun doublon, la ligne la plus récente gagne (`updated_at`) ; candidature sans dossier → lignes gardées, signalée dans la sortie ; formations des candidatures reprises cochées « Livret de suivi ».
- [ ] Bascule : l'écran et le PDF du livret d'apprentissage montrent la partie centre du socle ; plus aucune écriture `place = centre` dans `booklet_months` (garde-fou testé) ; « À traiter » et la mesure Qualiopi 11/28 comptent les pages centre du socle.
- [ ] Tous les tests `--filter=Booklet` et `--filter=Admissions` verts ; commit `feat(admissions): centre part of the apprenticeship booklet read from the follow-up booklet`.

### Task 7 : PDF centre, RGPD, docs

**Files :** `Sessions/Booklets/CentrePdf.php` + gabarit `documents/follow-up-booklet-centre.blade.php` (`{{ }}` seulement) ; `Sessions\Gdpr` (anonymisation : observations des pages de la personne, via `FicheLinks` ; export « livrets ») ; `tms/docs/sessions.md` (nouvelle section « Livrets de suivi »), `admissions.md` § 4 bis (renvoi), `admin.md` (droit), CHANGELOG (Non publié).

- [ ] Tests : PDF centre rendu (Gotenberg simulé) avec mois et visas ; anonymisation vide les observations, garde visa et mois ; export contient les pages.
- [ ] GREEN, pint, phpstan, lint, types ; commit `feat(sessions): centre booklet PDF, GDPR and docs`.
