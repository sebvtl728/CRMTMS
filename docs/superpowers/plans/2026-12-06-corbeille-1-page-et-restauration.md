# Corbeille de l'administrateur — livraison 1 : page et restauration

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** an administrator sees, in Administration › Corbeille, everything that users have moved to the trash, and restores it in one click, or gets a French message explaining why not. After 12 months an item leaves the trash.

**Architecture:** a Core registry `Core\Trash\TrashSources`, shaped like `TodoSources`. Each module registers one source per type in its `boot()`, with `list`, `restore` and an optional `purge` closure. `TrashList` merges the sources with an opaque composite cursor and reads the deleter from `audit_logs` in one query. A single restore service per type is used both by the page and by the existing « Restaurer » buttons. A daily command `tms:trash:purge` deletes for good only the leaf rows that nothing references.

**Tech Stack:** Laravel 12, PHP 8.4, PostgreSQL 17 (RLS), Inertia + React 19 / TypeScript, Pest.

**Spec:** `docs/superpowers/specs/2026-12-06-corbeille-administrateur-design.md`. § 6 and § 8 bis are authoritative.

## Global Constraints

- Each tenant table carries `tenant_id`, `BelongsToTenant` and RLS. Migrations are numbered after the last one (`ls tms/database/migrations | tail -1`; today `2027_02_11_000002`), go through `pgsql_owner`, and use UUID v7 keys.
- Module boundaries:
  - Core never imports a module.
  - A module never reads another module's tables.
  - Sessions reaches the CRM through `Crm\Public\*` only.
  - Admissions reaches Sessions through `Sessions\Public\*` only.
  - Checked by `ModuleBoundariesArchTest`.
- Messages shown to users are in French and raised through `UserFacingHttpException` (409 for an explained refusal). No raw SQL error ever reaches a user.
- No personal value in the logs. `audit_logs` is append-only. The `deleted` and `restored` events of `Auditable` stay as they are.
- New permission `trash.manage`:
  - Label: « Gérer la corbeille ».
  - Explanation: « Voir tout ce qui a été supprimé dans l'organisme et le restaurer. ».
  - No scope; granted by default to `admin_organisme` (added to `Permissions::core()`, `PermissionSync` grants it once).
  - Listed in `TWO_FACTOR_ADVISED`.
- Retention is 12 months, counted from `greatest(deleted_at, TrashRetention::SINCE)`.
  - `SINCE` is the date the feature goes live. Set it to the day this branch is merged; the plan uses `2026-12-15`.
  - An item older than the limit is no longer listed and no longer restorable.
- Out of scope: merged fiches (`merged_into_id` set) and anonymised people. They are never listed and never purged by the trash.
- TDD: write the failing test first. Pest runs through the worktree stack (skill `tms-worktree-tests`). `pint` and `phpstan` must be clean before each commit.
- Commits in English, conventional style, ending with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Restore under a trashed parent.** A note whose fiche is trashed, a séance whose session is trashed, a quote whose opportunity is trashed: each gives a 409 naming the parent. Nothing is half-restored.
2. **Unique clash at restore.** An affiliation re-created, a training code reused, a séance slot taken, a trainer person already a trainer: each gives an explained 409, never a 500. The transaction rolls back.
3. **Restore of a dossier.** Refused when another live dossier exists for the same quote, or when its candidature now points to another live dossier. A new dossier can be created from a quote whose dossier is trashed.
4. **The list with a failing source.** The page still renders the other sources and names the failing one. One `audit_logs` query per page, whatever the number of sources (query budget test).
5. **The purge never fires a cascading foreign key.** A trashed organisation with live opportunities, trashed for 13 months, keeps every row; it is only absent from the list. A trashed note 13 months old is deleted for good, with its file.

---

### Task 1: Core trash registry, listing and retention

**Files:**
- Create: `tms/app/Modules/Core/Trash/TrashSource.php`, `TrashSources.php`, `TrashQuery.php`, `TrashRow.php`, `TrashCursor.php`, `TrashList.php`, `TrashRetention.php`
- Test: `tms/tests/Feature/Core/Trash/TrashListTest.php`, `tms/tests/Unit/Core/Trash/TrashCursorTest.php`

**Interfaces:**
- Produces:
  - `final readonly class TrashSource`:
    - `__construct(string $key, string $label, string $morphAlias, Closure $list, Closure $restore, ?Closure $purge = null)`.
    - `$list`: `Closure(TrashQuery): list<TrashRow>`.
    - `$restore`: `Closure(string $id, User $by): ?string`, which returns the URL of the restored item or null.
    - `$purge`: `Closure(CarbonImmutable $cutoff): int`.
  - `TrashSources::register(TrashSource $source): void`, `TrashSources::all(): array<string, TrashSource>`, `TrashSources::get(string $key): TrashSource` (unknown key: 404).
  - `final readonly class TrashQuery`:
    - `__construct(?CarbonImmutable $before, ?string $beforeKey, ?string $beforeId, CarbonImmutable $notBefore, ?CarbonImmutable $from, ?string $search, int $limit)`.
    - Helper `apply(Builder $q, string $deletedAtColumn = 'deleted_at'): Builder`. It adds `onlyTrashed`, `deleted_at >= notBefore` (the retention limit), the optional `from`, the composite cursor condition and `orderByDesc(deleted_at)->orderByDesc(id)->limit(limit)`.
  - `final readonly class TrashRow`: `__construct(string $id, string $title, CarbonImmutable $deletedAt, ?string $detail = null, ?string $viewUrl = null)`.
  - `TrashCursor::encode(CarbonImmutable $at, string $key, string $id): string` and `TrashCursor::decode(?string $raw): ?array{at, key, id}`. Same shape as `TimelineCursor`: base64url JSON, µs precision; a malformed cursor gives null.
  - `TrashRetention`:
    - `SINCE = '2026-12-15'`, `MONTHS = 12`.
    - `notBefore(CarbonImmutable $now): CarbonImmutable`, which is `now − 12 months` but never before `SINCE − 12 months`, so that nothing expires before `SINCE + 12 months`.
    - `expiresOn(CarbonImmutable $deletedAt): CarbonImmutable`, which is `max(deletedAt, SINCE) + 12 months`.
  - `TrashList::page(?string $type, ?CarbonImmutable $from, ?string $search, ?string $cursor, int $limit = 50): array{rows: list<array{key, type, id, title, detail, deleted_at, expires_on, deleted_by, view_url}>, next: ?string, unavailable: list<string>}`.

- [ ] **Step 1: Write the failing tests.**
  - `TrashCursorTest`: a cursor round-trips with its microseconds; `decode('garbage')` returns null.
  - `TrashListTest`. Register two fake sources in the test, backed by two Auditable soft-deleting test models, or by `Note` and `Opportunity` once Task 4 exists. Use fake sources so this task stays independent. Cases:
    - `merges sources newest first and pages with the cursor`: 3 + 2 rows, `limit 2` gives pages 2 / 2 / 1, no duplicate and no gap.
    - `reads the deleter from the audit log in one query`: `deleted_by` is the user's name; « Traitement automatique » when `user_id` is null; « Inconnu » when there is no `deleted` line. Assert one `audit_logs` select with `DB::listen`.
    - `isolates a failing source`: a source whose list throws gives `unavailable === ['Label']`, the other rows are still there, and a `warning` is logged with the key and the class only.
    - `hides rows older than the retention limit`. Freeze `now` at `2028-01-10`: a row deleted `2027-01-09` is hidden, one deleted `2027-01-11` is shown. Freeze at `2027-06-01`: a row deleted `2026-01-01` is shown, because `SINCE` gives the grace year, and its `expires_on` is `2027-12-15`.
    - `filters by type and search`: type `crm.note` asks only that source; `search` reaches `TrashQuery::$search`.
- [ ] **Step 2: Run** `php artisan test --filter=Trash`. Expected: FAIL, the classes do not exist.
- [ ] **Step 3: Implement the classes above.**
  - `TrashList` asks every source for `limit` rows after the cursor, merges them by `(deleted_at desc, key desc, id desc)` and takes `limit`.
  - It then reads authors in one query: `AuditLog::where('event','deleted')`, `whereIn` over (`auditable_type`, `auditable_id`) pairs, latest per pair (`distinct on`), and joins `users` for the name.
  - It wraps each source in try/catch, as `TodoSources::for` does.
- [ ] **Step 4: Run.** Expected: PASS. Then `pint` and `phpstan` are clean.
- [ ] **Step 5: Commit** `feat(core): trash registry, merged listing and retention`.

### Task 2: Permission, page, menu and guide

**Files:**
- Modify:
  - `tms/app/Modules/Core/Access/Permissions.php`: add the constant `TRASH_MANAGE`, its label, `core()` and `TWO_FACTOR_ADVISED`.
  - `tms/resources/js/components/app-sidebar.tsx`: menu entry « Corbeille », section `organisme`, icon `Trash2`.
  - `tms/routes/web.php`: require the new route file.
  - `tms/app/Modules/Core/Guide/GuideServiceProvider.php`: section `core.admin.trash`, « La corbeille », `[Permissions::TRASH_MANAGE]`, placed after the audit section.
- Create:
  - `tms/routes/trash.php`.
  - `tms/app/Modules/Core/Trash/TrashController.php`: `index`, and `restore(string $key, string $id)` throttled with `throttle:trash-restore`, 30 per minute per user.
  - `tms/resources/js/pages/admin/trash/index.tsx`.
  - `tms/resources/guide/administration/corbeille.md`: starts with `# `, holds no permission name, and says that something trashed more than 12 months ago can only be recovered from a backup (`install.md`, « Exercice de reconstruction »).
- Test: `tms/tests/Feature/Core/Trash/TrashPageTest.php`

**Interfaces:**
- Consumes: `TrashList::page`, `TrashSources::get` (Task 1).
- Produces:
  - Routes `admin.trash.index` (GET `admin/corbeille`, query `type`, `depuis` = `7|30|90|all`, `q`, `curseur`) and `admin.trash.restore` (POST `admin/corbeille/{key}/{id}`).
  - Props `rows`, `next`, `unavailable`, `types` (list of `{key, label}`), `filters`.
  - Audit event `trash.restored` with `new_values` `{type: key, id}` and no title.

- [ ] **Step 1: Failing tests in `TrashPageTest`:**
  - `a user without trash.manage gets 403`.
  - `the administrator sees the page with types and rows`, via Inertia `assertInertia` with component `admin/trash/index`.
  - `restore calls the source, audits trash.restored and redirects back with « Restauré. »`.
  - `a source refusal comes back as the French message`: a 409 `UserFacingHttpException` becomes a flash error, not a 500.
  - `an unknown key is 404`.
  - `admin_organisme holds trash.manage after PermissionSync`.
  - Make `UserGuideCoverageTest` pass with the new section.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement the controller, routes and page.**
  - Page layout as in spec § 5: a table with Type, Élément, Supprimé par, Le, Jusqu'au and actions; filters; « Afficher plus » loads the `next` cursor; a confirmation dialog before restoring.
  - Use the existing shadcn components and tokens only (`DESIGN.md`). Dates are in French format, Paris time.
  - Messages: « Rien dans la corbeille. », and « Corbeille indisponible pour : … » for unavailable sources.
  - After a restore, call `router.flushAll()`, as the Qualité screens do.
- [ ] **Step 4: Run** the tests, then `npm run lint && npm run types && npm run build` (vite container). Expected: PASS.
- [ ] **Step 5: Commit** `feat(core): Administration › Corbeille page and trash.manage permission`.

### Task 3: Daily purge

**Files:**
- Create: `tms/app/Console/Commands/TrashPurge.php` (`tms:trash:purge`).
- Modify: `tms/routes/console.php`: `dailyAt('04:10')`, `withoutOverlapping()->onOneServer()`.
- Test: `tms/tests/Feature/Core/Trash/TrashPurgeTest.php`

**Interfaces:**
- Consumes: `TrashSources::all()`, `TrashRetention::notBefore`.
- Produces: for each tenant (`ForEachTenant::run`), each source that has a `purge` is called with `notBefore(now)`. One audit line `trash.purged` is written per source with a count > 0, with `new_values` `{type, count}` and no actor. A failing source is logged and the next one still runs.

- [ ] **Step 1: Failing tests:**
  - `calls purge with the retention limit for each tenant`, using fake sources and two tenants.
  - `a source without purge is skipped`.
  - `a failing purge does not stop the others`.
  - `audits trash.purged with the count only`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** the command, following `CrmGdprRetention` for the `ForEachTenant` pattern.
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `feat(core): daily purge of the trash after 12 months`.

### Task 4: CRM sources and restore fixes

**Files:**
- Create:
  - `tms/app/Modules/Crm/Trash/CrmTrash.php`: registers the sources, called from `CrmServiceProvider::boot()`.
  - `tms/app/Modules/Crm/Trash/CrmRestorer.php`: one public method per type.
- Modify:
  - `OrganisationController::restore` and `PersonController::restore`: delegate to `CrmRestorer`.
  - `Crm/Activities/Activity.php`: the `restored` hook dispatches `ActivityChanged`.
  - `Crm/Timeline/Note.php`, or `NoteController::destroy`: call `LastContact::recompute` after deleting and after restoring.
- Test: `tms/tests/Feature/Crm/Trash/CrmTrashTest.php`

**Interfaces:**
- Consumes: `TrashSource`, `TrashQuery::apply`, `TrashRow` (Task 1).
- Produces:
  - Source keys `crm.organisation`, `crm.person`, `crm.affiliation`, `crm.opportunity`, `crm.quote`, `crm.activity`, `crm.note`, `crm.attachment`.
  - `CrmRestorer::organisation|person|affiliation|opportunity|quote|activity|note|attachment(string $id, User $by): ?string`. Each runs in a transaction with `lockForUpdate` on the row.
- Rules, from spec § 6.2 and § 6.3:
  - **Organisation / Person.** The list excludes `merged_into_id` and anonymised people. Restore refuses:
    - a merged fiche, with « Cette fiche a été fusionnée dans une autre : elle ne se restaure pas. » ;
    - an anonymised person, with « Cette personne a été anonymisée : elle ne se restaure pas. ».

    A unique clash on an affiliation gives 409 « Un rattachement identique a été recréé entre-temps : supprimez-le puis restaurez. ». SIRET keeps its existing message. Affiliations trashed with the fiche come back, using the existing `cascadeRestore`. The title says « avec N rattachements » when N > 0. The `viewUrl` is the fiche page.
  - **Affiliation.** Listed only when the organisation and the person are both live, which excludes the cascade. Restore needs both live and the unique constraint free.
  - **Opportunity**: needs its fiche live. **Quote**: needs its opportunity live. **Activity**: needs its fiche and its opportunity live, and dispatches `ActivityChanged($id, responsible_user_id)` after commit. **Note / Attachment**: need the fiche live, then `LastContact::recompute`. An attachment with `file_deleted_at` set is refused: « Le fichier de cette pièce jointe a été effacé : elle ne se restaure pas. ».
  - Parent refusal message, used by every type: « Restaurez d'abord <type du parent> « <libellé> » (Administration › Corbeille). ».
  - Titles carry no personal value beyond what the fiche page already shows: the name of the fiche or of the opportunity, the quote number, the type and date of an action, the first 60 characters of a note.
  - `purge`: `crm.note` and `crm.attachment` force-delete rows past the cutoff, deleting the file through `TenantStorage` when it is still present. The other CRM types have no `purge`.

- [ ] **Step 1: Failing tests, one per rule above** (about 16). Among them:
  - `restoring a note under a trashed organisation is refused naming it`.
  - `restoring a person whose affiliation was re-created is a 409, not a 500`.
  - `restoring an activity dispatches ActivityChanged`.
  - `deleting then restoring a note recomputes last contact`.
  - `a 13-month-old trashed organisation with a live opportunity is purged nowhere`: `crm.organisation` has no purge, every row still exists, and it is absent from the list.
  - `a 13-month-old trashed note is force-deleted with its file`.
  - `the existing Restaurer button of an organisation goes through CrmRestorer`, for example a merged fiche gives the same message.
- [ ] **Step 2: Run** `--filter=CrmTrash`. Expected: FAIL.
- [ ] **Step 3: Implement** `CrmTrash` and `CrmRestorer`, plus the `Activity` and `Note` fixes.
- [ ] **Step 4: Run** `--filter=CrmTrash`, then the CRM suite (`--filter=Crm`) and `ModuleBoundariesArchTest`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(crm): trash sources and safe restore for fiches, opportunities, quotes, activities, notes, attachments`.

### Task 5: Sessions sources, dossier index fix and restore guards

**Files:**
- Create:
  - `tms/app/Modules/Sessions/Trash/SessionsTrash.php` (registered in `SessionsServiceProvider::boot`).
  - `tms/app/Modules/Sessions/Trash/SessionsRestorer.php`.
  - `tms/app/Modules/Sessions/Public/DossierRestoreGuards.php`: registry `register(string $key, Closure(string $dossierId): ?string $refusal)` and `refusal(string $dossierId): ?string`.
  - Migration `2027_02_11_000003_partial_dossiers_quote_unique.php`: drop the unique on `dossiers.quote_id` and recreate it `where deleted_at is null`.
- Modify:
  - `DossierController::restore`: delegate to `SessionsRestorer::dossier`.
  - `DossierFromQuote`: its existence check ignores trashed dossiers.
  - `Seances.php`: add `public function restore(Seance $seance): void`, with the same locks and month check as `delete`. It refuses on a taken slot, then calls `runScheduleHooks($locked, SeanceChanged::RESCHEDULED)` and `SeanceOutlook::touch`.
  - `SessionModules`: add a `restore` that recomputes the totals as delete does.
- Test: `tms/tests/Feature/Sessions/Trash/SessionsTrashTest.php`

**Interfaces:**
- Consumes: Task 1, and `Crm\Public\Fiches` for parent checks on the CRM side (trainer person, intra organisation).
- Produces:
  - Source keys `sessions.session`, `sessions.dossier`, `sessions.module`, `sessions.seance`, `sessions.note`, `sessions.task`, `sessions.visit`, `sessions.room`, `sessions.trainer`.
  - `DossierRestoreGuards`, used by Task 6.
- Rules:
  - **Session.** Uses the existing `SessionWriter::restore`.
  - **Dossier:**
    - refused if another live dossier has the same `quote_id`: « Un autre dossier a été créé depuis ce devis : il ne peut pas y en avoir deux. » ;
    - refused if a `DossierRestoreGuards` closure returns a refusal;
    - refused if the account organisation or person is trashed.
  - **Module** and **Séance**: need the session live, and the module for a séance. The month must be open (`Seances::assertMonthOpen`). A séance needs its slot free: « Une autre séance occupe déjà ce créneau. ».
  - **Note**, **Task**, **Visit**: need the session or the dossier live.
  - **Room**: no parent.
  - **Trainer**: refused if the person is trashed or already a live trainer. On success the message says « Restauré. Le lien au compte utilisateur est à refaire sur la fiche du formateur. ».
  - `purge`: `sessions.note`, `sessions.task`, `sessions.room` (unused), and `sessions.seance` (no attendance row, no signature slot, checked through the existing `Seances::hasAttendance`) force-delete past the cutoff. Sessions, dossiers, modules, visits and trainers have no `purge`.

- [ ] **Step 1: Failing tests, one per rule.** Among them:
  - `a new dossier can be created from a quote whose dossier is trashed`. This one fails today on the unique index.
  - `restoring that old dossier is then refused`.
  - `restoring a séance in a closed month is refused`.
  - `restoring a séance reruns the schedule hooks` (planned hours back to their value before the delete).
  - `restoring a séance whose slot is taken is a 409`.
  - `a trainer restore refused when the person is already a trainer`.
  - `a 13-month-old trashed session is never purged`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement**, then run `migrate --database=pgsql_owner` on the test stack.
- [ ] **Step 4: Run** `--filter=SessionsTrash`, the Sessions suite (`--filter=Sessions`) and `ModuleBoundariesArchTest`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(sessions): trash sources and safe restore for sessions, dossiers, modules, séances, notes, tasks, visits, rooms, trainers`.

### Task 6: Catalogue and Admissions sources

**Files:**
- Create:
  - `tms/app/Modules/Catalogue/Trash/CatalogueTrash.php` and `CatalogueRestorer.php`.
  - `tms/app/Modules/Admissions/Trash/AdmissionsTrash.php` and `AdmissionsRestorer.php`.
- Modify:
  - `Catalogue/Training.php`: stop hard-deleting the `brochure_trainings` pivot on soft delete. Keep the pivot rows. Every reader of the pivot must ignore trashed trainings: grep `brochure_trainings` and add a test.
  - `CandidatureController::restore`: delegate to `AdmissionsRestorer::candidature`.
  - `AdmissionsServiceProvider::boot`: register a `DossierRestoreGuards` closure. It refuses with « La candidature de ce dossier a été rattachée à un autre dossier entre-temps. » when the candidature linked to the dossier now has a different live `dossier_id`.
- Test: `tms/tests/Feature/Catalogue/Trash/CatalogueTrashTest.php`, `tms/tests/Feature/Admissions/Trash/AdmissionsTrashTest.php`

**Interfaces:**
- Consumes: Task 1, and `Sessions\Public\DossierRestoreGuards` (Task 5).
- Produces: source keys `catalogue.training`, `catalogue.brochure`, `admissions.candidature`, `admissions.online_test`.
- Rules:
  - **Training**: refused if a live training took the code (« Une autre formation utilise déjà le code « … ». ») or the source identifier. Its brochure links come back with it.
  - **Brochure** and **Online test**: no parent.
  - **Candidature**: refused if the person is trashed or anonymised (through `Crm\Public\Fiches`).
  - `purge`: none for the catalogue (a sent brochure version stays downloadable, spec § Plaquettes); `admissions.online_test` only when no sending references it.

- [ ] **Step 1: Failing tests, one per rule**, plus `a trashed dossier whose candidature moved on is refused through the guard`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** both filters, the Catalogue and Admissions suites, and `ModuleBoundariesArchTest`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(catalogue,admissions): trash sources and safe restore`.

### Task 7: Documentation and release notes

**Files:**
- Modify:
  - `tms/docs/admin.md`: new § « Corbeille »: who, what, 12 months, what is not in it, and the backup recourse.
  - `tms/docs/data-dictionary.md`: partial index on `dossiers.quote_id`, `brochure_trainings` kept on trash.
  - `tms/docs/install.md`: in « Exercice de reconstruction », one paragraph on reading an old item on the drill machine.
  - `tms/docs/crm.md` and `tms/docs/sessions.md`: one line each: « un administrateur peut aussi restaurer depuis Administration › Corbeille ».
  - `tms/CHANGELOG.md`, `## [Unreleased]`.
  - `CLAUDE.md`: a short « Corbeille » architecture block, `TrashSources` included.
- Test: the full suite.

- [ ] **Step 1: Write** the documentation.
- [ ] **Step 2: Run** the full suite, `pint`, `phpstan`, and the vite lint, types and build. Expected: all green.
- [ ] **Step 3: Commit** `docs: administrator trash`.
