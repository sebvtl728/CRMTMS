# Marchés publics M1 (socle) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Nouveau module `Marches` : engagements publics avec lots, rattachement des sessions et des financements aux lots, comptes de places fondés sur les stagiaires financés par le lot.

**Architecture:** Module `tms/app/Modules/Marches/` propriétaire de 5 tables (RLS, `BelongsToTenant`). Il lit Sessions par `Sessions\Public\Billing` (étendu) et un nouveau `Sessions\Public\SessionLookup`, le CRM par `Crm\Public\Funders`/`FicheBlocks`, le Catalogue par `Trainings`/`TrainingUsage`. Il s'affiche chez les autres par `SessionBlocks`, `DossierBlocks`, `FicheBlocks`. Aucun autre module n'importe Marches.

**Tech Stack:** Laravel 12 / PHP 8.4, PostgreSQL 17 (RLS), Inertia + React 19 / TypeScript, shadcn, Pest.

**Spec:** `docs/superpowers/specs/2026-12-10-marches-m1-socle-design.md` (validée le 2026-12-10). Lire aussi `CLAUDE.md` (racine), `tms/app/Modules/Finance/CLAUDE.md` (modèle Funders), `tms/app/Modules/Sessions/CLAUDE.md`, skills `tms-new-table`, `tms-query-budget`, `tms-worktree-tests`.

## Global Constraints

- Toute table : `tenant_id uuid not null`, `Rls::enable`, modèle `BelongsToTenant` + `Auditable`, UUID v7 ; migrations numérotées après `2027_02_14_000001` (vérifier `ls tms/database/migrations | tail -1` au moment d'écrire), jouées avec `--database=pgsql_owner`.
- Listes métier = référentiels par organisme : colonnes stockent l'**id** de `reference_items`, déclarées par `ReferenceUsage::register` ; comportement lu dans `meta` (`meta.billing`, `meta.unit`), jamais dans `code`.
- Montants `numeric(12,2)` en base, centimes entiers en PHP (`brick/math`), jamais de float ; dates en jours de Paris.
- Interface et messages en français ; erreurs affichées par `UserFacingHttpException` ou erreur de validation.
- Droits par permission + périmètre (`own` = responsable ou créateur, `das`, `all`), jamais par nom de rôle ; `Route::bind` → 404 hors périmètre.
- Marches n'atteint les autres modules que par `Sessions\Public\*`, `Crm\Public\*`, `Catalogue\(Trainings|TrainingData|TrainingUsage)`, Core ; Sessions, Crm, Catalogue, Core, Connectors, Finance n'importent jamais Marches.
- UI : `DESIGN.md`, tokens Tailwind et composants shadcn existants, aucune couleur en dur.
- Commits en anglais, conventionnels, tests verts avant chaque commit ; tests lancés via la pile Docker du worktree (skill `tms-worktree-tests`).

## Review Focus

1. **Financement qui couvre tout le dossier** (ni `enrolment_id` ni `dossier_line_id`) avec plusieurs stagiaires : chaque inscription non annulée du dossier compte une place, une seule fois → test `counts every enrolment of a dossier-wide funding once` (Task 5).
2. **Deux financements du même lot couvrant le même stagiaire** (ex. avance + solde) : une seule place → test `counts an enrolment covered twice in the same lot once` (Task 5).
3. **Changement d'acheteur d'un engagement qui a des financements rattachés** : refusé (422 « Des financements de cet acheteur sont rattachés ») pour ne pas laisser des liens incohérents → test dans Task 3.
4. **Formation retirée d'un lot alors qu'une session de cette formation y est rattachée** : refusée (422) → test dans Task 3.
5. **Utilisateur `das` qui voit une session hors de ses DAS dans le sélecteur** : `SessionLookup::search` respecte la visibilité Sessions → test dans Task 2.

---

### Task 1: Squelette du module, droits, référentiels, frontières

**Files:**
- Create: `tms/app/Modules/Marches/MarchesServiceProvider.php`, `tms/app/Modules/Marches/Permissions.php`
- Create: `tms/database/migrations/2027_02_15_000001_seed_commitment_references.php`
- Modify: `tms/bootstrap/providers.php` (après `FinanceServiceProvider`), `tms/app/Modules/Core/References/ReferenceList.php`, `tms/app/Modules/Core/References/CapFormationReferenceSeeder.php` (si les nouveaux organismes y prennent leurs valeurs par défaut — suivre `payment_method`)
- Test: `tms/tests/Feature/Marches/PermissionsTest.php`, `tms/tests/Arch/ModuleBoundariesArchTest.php`

**Interfaces:**
- Produces: `Marches\Permissions::VIEW = 'marches.view'`, `MANAGE = 'marches.manage'`, `GROUP = 'Marchés publics'`, `all()`, `scoped()` (les deux), `defaultsFor(Role)`, `defaultScopesFor(Role)` ; `ReferenceList::CommitmentType = 'commitment_type'`, `CommitmentBillingMode = 'commitment_billing_mode'`, `PricingUnit = 'pricing_unit'`.

- [ ] **Step 1: Tests qui échouent**
  - `PermissionsTest` : `registers marches.view and marches.manage as scoped` ; `gives admin and direction both rights on all` ; `gives responsable DAS both rights on das` ; `gives assistant view on all only`.
  - `ReferencesSeedTest` (même fichier) : chaque organisme a `commitment_type` = [Marché, Accord-cadre, Convention / subvention, Aide individuelle] ; `commitment_billing_mode` = [Par dossier (`meta.billing=dossier`), Global par lot (`lot_hours`), Forfait par place (`per_place`), Avance – acomptes – solde (`schedule`)] ; `pricing_unit` = [Heure stagiaire (`meta.unit=hour`), Place (`place`), Forfait (`flat`)].
  - `ModuleBoundariesArchTest` : `keeps Sessions, Crm, Catalogue, Core, Connectors and Finance free of any reference to the Marches module` ; `lets Marches reach the other modules through their public services only` (regex calquée sur `FINANCE_FOREIGN_REFERENCE`, allowlist : `Marches|Core`, `Sessions\Public`, `Crm\Public`, `Catalogue\(Trainings|TrainingData|TrainingUsage)`).
- [ ] **Step 2: Lancer** `docker compose exec app php artisan test --filter='Marches|ModuleBoundaries'` → FAIL (classe absente).
- [ ] **Step 3: Implémenter** : provider qui appelle `CorePermissions::registerModule('marches', Permissions::all(), Permissions::defaultsFor(...), Permissions::labels(), Permissions::GROUP, Permissions::scoped(), Permissions::defaultScopesFor(...))` ; libellés « Consulter les marchés publics » / « Gérer les marchés publics » ; migration de données par organisme (`set_config('app.tenant_id', …)`, comme `2027_01_17_000002_seed_payment_methods`).
- [ ] **Step 4: Lancer** la même commande + `php artisan test tests/Arch` → PASS.
- [ ] **Step 5: Commit** `feat(marches): add module skeleton, permissions and reference lists`

### Task 2: Services publics de Sessions pour Marches

**Files:**
- Create: `tms/app/Modules/Sessions/Public/SessionLookup.php`
- Modify: `tms/app/Modules/Sessions/Public/Billing.php`
- Test: `tms/tests/Feature/Sessions/PublicForMarchesTest.php` (supports `Sessions/Support/lot2a.php`, `planning.php`)

**Interfaces:**
- Produces:
  - `SessionLookup::many(array $ids): array<string, array{id: string, label: string, number: string, training_id: string, das_id: string, starts_on: string, ends_on: string, status: string}>` (sessions à la corbeille absentes)
  - `SessionLookup::search(User $viewer, string $q, ?array $trainingIds = null, int $limit = 20): list<array{id, label, number, training_id, starts_on, ends_on}>` (visibilité `SessionsVisibility::sessions` avec `sessions.sessions.view`)
  - `SessionLookup::canView(User $viewer, string $sessionId): bool`
  - `Billing::fundingCoverage(array $fundingIds): array<string, array{status: string, funder_organisation_id: ?string, dossier_id: string, enrolments: list<array{id: string, status: string, training_session_id: string}>}>` — couverture : `enrolment_id` → cette inscription ; sinon `dossier_line_id` → inscriptions non annulées de la ligne ; sinon inscriptions non annulées du dossier ; sessions et dossiers à la corbeille exclus
  - `Billing::fundingsOfDossier(string $dossierId): list<array{id, funder_organisation_id: ?string, funder_name: string, type_label: string, amount_cents: int, status: string, agreement_number: ?string, session_ids: list<string>}>`

- [ ] **Step 1: Tests qui échouent** : `covers the targeted enrolment only` ; `covers the non cancelled enrolments of the targeted line` ; `covers every non cancelled enrolment of a dossier-wide funding` ; `leaves out trashed sessions` ; `search returns only sessions in the viewer's DAS for a das scope` (Review Focus 5) ; `many runs in at most 2 queries for 30 sessions` et `fundingCoverage runs in at most 3 queries for 30 fundings` (`tms-query-budget`).
- [ ] **Step 2: Lancer** `--filter=PublicForMarchesTest` → FAIL.
- [ ] **Step 3: Implémenter** dans les fichiers ci-dessus (requêtes groupées `whereIn`, `EnrolmentStatus` en valeurs de chaîne dans le résultat).
- [ ] **Step 4: Lancer** → PASS, puis `--filter=Sessions` pour la non-régression.
- [ ] **Step 5: Commit** `feat(sessions): expose session lookup and funding coverage for public commitments`

### Task 3: Tables, modèles et écriture des engagements et lots

**Files:**
- Create: migration `2027_02_15_000002_create_public_commitments_tables.php` (les 5 tables de la spec § 4, avec CHECK `ends_on >= starts_on`, `places >= 0`, `unit_price >= 0`, `max_amount >= 0`, uniques : (`tenant_id`, `buyer_organisation_id`, `reference`) partiel hors corbeille et `reference` non nul ; (`commitment_id`, `number`) partiel hors corbeille ; (`lot_id`, `training_id`) ; `training_session_id` ; `funding_id`)
- Create: `Marches/Commitments/PublicCommitment.php`, `CommitmentLot.php`, `CommitmentLotTraining.php`, `CommitmentSessionLink.php`, `CommitmentFundingLink.php`, `Commitments/CommitmentWriter.php`, `Commitments/CommitmentState.php` (enum `upcoming|current|ended`), `MarchesVisibility.php`
- Modify: `MarchesServiceProvider` (`ReferenceUsage::register` des 3 colonnes, `TrainingUsage::register('marches.lots', …)`, `MorphAliases` si besoin)
- Test: `tms/tests/Feature/Marches/CommitmentWriterTest.php`

**Interfaces:**
- Produces:
  - `CommitmentWriter::create(array $data, User $by): PublicCommitment` — crée le lot « 1 » « Lot unique » ; `update(PublicCommitment, array $data, User $by)`, `delete(PublicCommitment, User $by)` (logique) ; `saveLot(PublicCommitment, array $lot, User $by): CommitmentLot` (clé `id` absente = création), `deleteLot(CommitmentLot, User $by)`
  - `$data` : `type_id, buyer_organisation_id, reference?, title, das_id?, starts_on, ends_on, max_amount?` (texte au format français), `billing_mode_id?, responsible_user_id?, notes?` ; `$lot` : `number, title, places?, unit_price?, pricing_unit_id?, hours?, training_ids: list<string>`
  - `PublicCommitment::state(CarbonImmutable $today): CommitmentState`
  - `MarchesVisibility::commitments(User $u, string $permission): Builder` (own : `responsible_user_id` ou `created_by` ; das : `das_id` dans les DAS de l'utilisateur via `Crm\Public\UserDas` ; all)

- [ ] **Step 1: Tests qui échouent** : `creates a commitment with a default single lot` ; `refuses a buyer that is not a funder` (422 « Choisissez un financeur de l'annuaire ») ; `refuses a duplicate reference for the same buyer` ; `refuses ends_on before starts_on` ; `refuses to change the buyer while fundings are linked` (Review Focus 3) ; `refuses to remove a training from a lot while a session of it is linked` (Review Focus 4) ; `refuses to delete a lot with links` (409) ; `blocks deleting a training used by a lot` ; `state is upcoming, current, ended in Paris days` ; `visibility own/das/all` ; `audits without notes in clear`.
- [ ] **Step 2: Lancer** `--filter=CommitmentWriterTest` → FAIL.
- [ ] **Step 3: Implémenter** (transaction + `lockForUpdate` de l'engagement pour les lots ; montants via `brick/math`).
- [ ] **Step 4: Lancer** → PASS ; `php artisan test tests/Arch` → PASS (tenant, RLS).
- [ ] **Step 5: Mettre à jour** `tms/docs/data-dictionary.md` (5 tables) ; **Commit** `feat(marches): store public commitments and lots`

### Task 4: Rattachements et proposition de lot

**Files:**
- Create: `Marches/Links/SessionLinks.php`, `Marches/Links/FundingLinks.php`, `Marches/Links/LotProposal.php`
- Test: `tms/tests/Feature/Marches/LinksTest.php`

**Interfaces:**
- Consumes: `SessionLookup::many|canView`, `Billing::fundingCoverage|fundingsOfDossier|allows`.
- Produces: `SessionLinks::attach(CommitmentLot $lot, string $sessionId, User $by): void`, `detach(string $sessionId, User $by): void`, `lotsOf(array $sessionIds): array<string, CommitmentLot>` ; `FundingLinks::attach(CommitmentLot $lot, string $fundingId, User $by): void`, `detach(string $fundingId, User $by): void`, `lotsOf(array $fundingIds): array<string, CommitmentLot>` ; `LotProposal::for(string $fundingId): ?CommitmentLot`.

- [ ] **Step 1: Tests qui échouent** : `attaches a session whose training the lot covers` ; `refuses a session whose training the lot does not cover` (422) ; `a lot without trainings covers any training` ; `moves a session to another lot by detach then attach only` (unique → 422 si déjà rattachée) ; `refuses a session the user cannot view` (404) ; `attaches a funding of the buyer` ; `refuses a funding of another funder` (422) ; `refuses a refused funding` (422) ; `proposes the lot when every covered session is linked to the same lot of that buyer` ; `proposes nothing when covered sessions span two lots or none`.
- [ ] **Step 2: Lancer** `--filter=LinksTest` → FAIL.
- [ ] **Step 3: Implémenter**.
- [ ] **Step 4: Lancer** → PASS.
- [ ] **Step 5: Commit** `feat(marches): link sessions and fundings to lots`

### Task 5: Comptes de places

**Files:**
- Create: `Marches/Places/PlaceCounts.php`
- Test: `tms/tests/Feature/Marches/PlaceCountsTest.php`

**Interfaces:**
- Consumes: `FundingLinks`, `Billing::fundingCoverage`, `SessionLinks::lotsOf`.
- Produces: `PlaceCounts::forLots(array $lotIds): array<string, array{bought: ?int, entered: int, abandoned: int, waitlisted: int, remaining: ?int}>` ; `PlaceCounts::forCommitments(array $commitmentIds): array<string, same shape>` (`remaining` nul si un lot n'a pas de `places`) ; `PlaceCounts::unfundedInSessions(array $lotIds): array<lotId, array<sessionId, int>>` (inscriptions `held` des sessions rattachées sans financement rattaché au lot).

Règle : entrée = inscription couverte en `enrolled|confirmed|abandoned`, financement non refusé, comptée une fois par lot ; `waitlisted` à part ; `remaining = bought − entered` (peut être négatif).

- [ ] **Step 1: Tests qui échouent** : `counts confirmed and abandoned, not cancelled` ; `counts waitlisted apart` ; `ignores refused fundings` ; `counts every enrolment of a dossier-wide funding once` (Review Focus 1) ; `counts an enrolment covered twice in the same lot once` (Review Focus 2) ; `counts only funded trainees of a mixed session` (Région + OPCO) ; `remaining goes negative on overrun` ; `commitment remaining is null when one lot has no places` ; `reports unfunded trainees of a linked session` ; `forLots runs in at most 4 queries for 20 lots`.
- [ ] **Step 2: Lancer** `--filter=PlaceCountsTest` → FAIL.
- [ ] **Step 3: Implémenter**.
- [ ] **Step 4: Lancer** → PASS.
- [ ] **Step 5: Commit** `feat(marches): count places from funded trainees`

### Task 6: Écrans Marchés publics (liste, formulaire, fiche)

**Files:**
- Create: `tms/routes/marches.php` (préfixe `marches`, middleware comme `routes/finance.php`), `Marches/Http/CommitmentController.php`, `Marches/Http/CommitmentLinkController.php`, `Marches/Http/CommitmentRequest.php`
- Create: `tms/resources/js/pages/marches/index.tsx`, `form.tsx`, `show.tsx`, `tms/resources/js/components/marches/lots-editor.tsx`, `places-badge.tsx`
- Modify: navigation (entrée « Marchés publics », droit `marches.view`), `tms/routes/web.php` si les fichiers de routes y sont inclus
- Test: `tms/tests/Feature/Marches/CommitmentPagesTest.php`

**Interfaces:**
- Consumes: Tasks 3–5 ; `Crm\Public\Funders::all()` pour la liste des acheteurs ; `Catalogue\Trainings` pour les formations.
- Produces: routes nommées `marches.index`, `marches.create`, `marches.store`, `marches.show`, `marches.edit`, `marches.update`, `marches.destroy`, `marches.lots.save`, `marches.lots.destroy`, `marches.sessions.attach`, `marches.sessions.detach`, `marches.sessions.search`, `marches.fundings.attach`, `marches.fundings.detach` ; `Route::bind('commitment')` → 404 hors périmètre `marches.view`.

- [ ] **Step 1: Tests qui échouent** : `lists commitments with state and places, filtered by buyer, type, state, DAS` ; `index runs in a bounded number of queries for 30 commitments` ; `show exposes lots, counts, linked sessions with unfunded warnings and linked fundings` ; `store and update validate in French` ; `404 outside scope` ; `403 without manage on write routes`.
- [ ] **Step 2: Lancer** `--filter=CommitmentPagesTest` → FAIL.
- [ ] **Step 3: Implémenter** contrôleurs et pages (dépassement : « Dépassement de N places » en couleur d'alerte du design system ; états « À venir », « En cours », « Terminé »).
- [ ] **Step 4: Lancer** → PASS ; `docker compose run --rm vite sh -c "npm run lint && npm run types && npm run build"` → succès.
- [ ] **Step 5: Commit** `feat(marches): add public commitments pages`

### Task 7: Blocs session, dossier et fiche financeur

**Files:**
- Create: `Marches/Blocks/SessionCommitmentBlock.php`, `DossierCommitmentBlock.php`, `FunderCommitmentsBlock.php`
- Create: `tms/resources/js/components/marches/session-commitment-block.tsx`, `dossier-commitment-block.tsx` ; Modify: `tms/resources/js/components/session-blocks.tsx`, `dossier-blocks.tsx` (registres de composants)
- Modify: `MarchesServiceProvider` (`SessionBlocks::register('marches.session', …)`, `DossierBlocks::register('marches.dossier', …, position < celle du bloc Facturation de Finance)`, `FicheBlocks::register('organisation', 'marches.funder', …)`)
- Test: `tms/tests/Feature/Marches/BlocksTest.php`

**Interfaces:**
- Consumes: `SessionLinks`, `FundingLinks`, `LotProposal::for`, `PlaceCounts::forLots`, `Billing::fundingsOfDossier`, `DossierBlocks::positionOf`.

- [ ] **Step 1: Tests qui échouent** : `session block shows the linked lot and its remaining places` ; `session block offers current commitments whose lots cover the training` ; `session block is null without marches.view` ; `dossier block lists only fundings whose funder is a commitment buyer` ; `dossier block preselects the proposed lot without writing` ; `dossier block sits before billing` ; `funder fiche lists its commitments with places`.
- [ ] **Step 2: Lancer** `--filter=BlocksTest` → FAIL.
- [ ] **Step 3: Implémenter**.
- [ ] **Step 4: Lancer** → PASS, puis la suite complète `docker compose exec app php artisan test` → PASS ; `vendor/bin/pint` et `vendor/bin/phpstan analyse --memory-limit=1G` → propres.
- [ ] **Step 5: Commit** `feat(marches): show commitments on sessions, dossiers and funders`

### Task 8: Documentation

**Files:**
- Create: `tms/docs/marches.md` (guide utilisateur : créer un engagement, lots, rattacher sessions et financements, lire les places, règle « stagiaires financés »), `tms/app/Modules/Marches/CLAUDE.md` (frontières, règle de comptage, services publics consommés)
- Modify: `MarchesServiceProvider` (`UserGuide::register(new GuideSection(...))` avec droit `marches.view`), `tms/docs/admin.md` (3 référentiels, 2 droits), `tms/CHANGELOG.md` (`[Non publié]`)
- Test: `tms/tests/Arch/UserGuideCoverageTest.php` (existant)

- [ ] **Step 1: Lancer** `php artisan test tests/Arch/UserGuideCoverageTest.php` après enregistrement de la section → FAIL tant que le fichier manque.
- [ ] **Step 2: Écrire** les documents.
- [ ] **Step 3: Lancer** → PASS.
- [ ] **Step 4: Commit** `docs(marches): user guide, admin and architecture notes`
