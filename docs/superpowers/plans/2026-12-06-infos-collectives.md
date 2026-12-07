# Infos collectives Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let a DAS manager run an « information collective »: attendees fill their full record on their phone via a QR code (or the manager fills it for them), records wait « à vérifier », and validation creates/completes the CRM person and one candidature « Identifié » per training ticked.

**Architecture:** New folder `tms/app/Modules/Admissions/InfoMeetings/` (meeting, link, entries, review), three RLS tables, public routes `info-collective/{token}`. CRM writes go only through new methods of `Crm\Public\Trainees`; candidatures through the existing `CandidatureWriter::create`. Rights = those of the candidatures (no new permission).

**Tech Stack:** Laravel 12 / PHP 8.4, PostgreSQL 17 RLS, Inertia + React 19 / TS, shadcn, Pest.

**Spec:** `docs/superpowers/specs/2026-12-06-infos-collectives-design.md` (authority; § numbers below refer to it).

## Global Constraints

- Every table: `tenant_id uuid not null`, `BelongsToTenant`, `Rls::enable`, UUID v7 (`HasUuids`). Migrations after `2027_02_11_000003_partial_dossiers_quote_unique.php` (`2027_02_12_000001…`). Run migrations with `--database=pgsql_owner`.
- Admissions reaches the CRM only via `Crm\Public\*`, the catalogue via `Trainings` / `TrainingUsage`; add `info_meetings`, `info_meeting_trainings`, `info_meeting_entries` to `ADMISSIONS_TABLES` in `tests/Arch/ModuleBoundariesArchTest.php`.
- Reference values stored as ids, declared with `ReferenceUsage::register`.
- French UI and messages, Paris days (`CarbonImmutable::now('Europe/Paris')`), user-facing errors via `UserFacingHttpException` or validation errors.
- No personal value in `audit_logs` or logs; `InfoMeetingEntry` is **not** `Auditable`; `InfoMeeting` is `Auditable` (no personal field).
- Rights: view `admissions.candidatures.view`; write `admissions.candidatures.update`; trash `admissions.candidatures.delete`; scope never by role name.
- UI per `DESIGN.md`, shadcn components, tokens only.
- Commits in English, conventional; tests green before each commit (use skill `tms-worktree-tests` for Pest / pint / phpstan in this worktree; front: `docker compose run --rm vite sh -c "npm run lint && npm run types && npm run build"`).
- Do not touch `tms/app/Modules/Core/Backups/` nor `tms/ops/` (other session).

## Review Focus

1. A whole room on one IP posting ~20 records in 3 minutes must not be throttled (limiter keyed by token hash + IP, POST limit 60/min) — test in Task 4.
2. The same person submitting twice (double tap, back button) must produce two pending entries the manager can discard, never two CRM people silently — covered by review never auto-validating public entries (Task 5 test « public entries stay pending »).
3. A referential value deactivated between submission and validation (situation, level, origin) must not block validation: keep the stored id if still existing, drop it to null otherwise — test in Task 5.
4. A training removed from the catalogue (trashed) after being ticked: the candidature for it is skipped with a line « formation retirée du catalogue », others still created — test in Task 5.
5. Opening the QR link on another day, after close, after reopen (old token), or for a trashed meeting must all show the same 404 page — test in Task 4.

---

### Task 1: Tables and models

**Files:**
- Create: `tms/database/migrations/2027_02_12_000001_create_info_meetings.php`
- Create: `tms/app/Modules/Admissions/InfoMeetings/InfoMeeting.php`, `InfoMeetingEntry.php`
- Modify: `tms/app/Modules/Admissions/AdmissionsServiceProvider.php` (MorphAliases, `registerReferenceUsage`, `registerTrainingUsage`)
- Modify: `tms/tests/Arch/ModuleBoundariesArchTest.php` (`ADMISSIONS_TABLES`)
- Modify: `tms/docs/data-dictionary.md`
- Test: `tms/tests/Feature/Admissions/InfoMeetings/InfoMeetingModelTest.php`

**Interfaces:**
- Produces:
  - Table `info_meetings`: `id`, `tenant_id`, `title varchar(150)`, `das_id uuid` (FK `reference_items`), `origin_id uuid null` (FK `reference_items`), `responsible_user_id uuid null` (FK users, null on delete), `starts_at timestamptz`, `ends_at timestamptz` (CHECK ends_at > starts_at), `location varchar(200) null`, `token_hash char(64) null unique`, `token_encrypted text null`, `link_closed_at timestamptz null`, `created_by`, `updated_by`, timestamps, `deleted_at`.
  - Table `info_meeting_trainings`: `tenant_id`, `info_meeting_id` (FK cascade), `training_id uuid` (no FK: catalogue table), PK (`info_meeting_id`, `training_id`), index `training_id`.
  - Table `info_meeting_entries`: `id`, `tenant_id`, `info_meeting_id` (FK cascade), `status varchar(10)` CHECK in (`pending`,`validated`,`discarded`), `source varchar(10)` CHECK in (`public`,`staff`), `data text null` (encrypted array), `consent_at timestamptz`, `submitted_at timestamptz`, `entered_by uuid null` (users), `reviewed_by uuid null`, `reviewed_at timestamptz null`, `discard_reason varchar(300) null`, `person_id uuid null` (no FK: CRM table), `candidature_ids jsonb not null default '[]'`, timestamps; index (`info_meeting_id`, `status`), index `person_id`.
  - `InfoMeeting` (Auditable, BelongsToTenant, HasUuids, SoftDeletes): `MORPH_ALIAS = 'info_meeting'`; casts immutable datetimes, `token_encrypted` → `encrypted`; hidden token columns; `entries(): HasMany`; `trainingIds(): list<string>` (ordered by insertion via `DB::table('info_meeting_trainings')`); `day(): string` = `starts_at` in Paris, `Y-m-d`; `$auditIgnore` = token columns, `created_by`, `updated_by`.
  - `InfoMeetingEntry` (BelongsToTenant, HasUuids): consts `PENDING`, `VALIDATED`, `DISCARDED`, `PUBLIC`, `STAFF`; `data` cast `encrypted:array`, `candidature_ids` cast `array`; `meeting(): BelongsTo`.
  - `ReferenceUsage::register(ReferenceList::Das, 'info_meetings', 'das_id')`, same for `ContactOrigin` / `origin_id`; `TrainingUsage::register('info_meetings', fn ($id) => DB::table('info_meeting_trainings')->where('training_id', $id)->exists())`.

- [ ] **Step 1: Write the failing test** — `it('stores an encrypted entry and lists the meeting trainings')`: create a meeting with two trainings (adTraining) and an entry with `data = ['last_name' => 'Durand']`; assert `DB::table('info_meeting_entries')->value('data')` does not contain `Durand`, `$entry->fresh()->data['last_name'] === 'Durand'`, `$meeting->trainingIds()` equals the two ids in order; `it('refuses to delete a DAS used by a meeting')` via the reference usage guard (same assertion style as existing ReferenceUsage tests).
- [ ] **Step 2: Run** `php artisan test --filter=InfoMeetingModelTest` → FAIL (class not found).
- [ ] **Step 3: Write migration (with `Rls::enable` on the three tables), models, registrations, arch-test tables, data-dictionary section « Infos collectives ».**
- [ ] **Step 4: Run** the test plus `--filter=ArchTest` → PASS.
- [ ] **Step 5: Commit** `feat(admissions): info meeting tables and models`.

### Task 2: CRM public API for the review

**Files:**
- Modify: `tms/app/Modules/Crm/Public/Trainees.php`
- Test: `tms/tests/Feature/Crm/TraineesInfoMeetingTest.php`

**Interfaces:**
- Produces (on `Crm\Public\Trainees`):
  - `FIELDS` gains `address_line1`, `address_line2`; `create()` also accepts `education_level_id`, `professional_situation_id` (validated as in `updateProfile`) and `das_ids` (already).
  - `similar(array $data): list<array{id: string, last_name: string, first_name: ?string, birth_date: ?string, organisation_label: ?string}>` — `DuplicateFinder::forPerson` on the normalised fields, anonymised excluded, same rows as `DuplicateTrainee`.
  - `COMPARABLE = ['civility','first_name','last_name','birth_date','email','mobile','phone','address_line1','address_line2','postal_code','city','education_level_id','professional_situation_id']`.
  - `comparable(string $personId): ?array<string, ?string>` — the COMPARABLE values (dates `Y-m-d`), null if missing/anonymised.
  - `complete(string $personId, array $data, list<string> $replace, User $by): bool` — returns false (writes nothing) unless `CrmVisibility::allows($by, Permissions::FICHES_UPDATE, $person)`; fills empty COMPARABLE fields from `$data`, overwrites the keys in `$replace`; validated with `PersonRequest::fieldRules()` / reference rules; one transaction; `Person::update` (audit keeps personal values masked).
  - `addDas(string $personId, string $dasId): void` — `DasLinks::add`.

- [ ] **Step 1: Write failing tests**: `similar` returns the existing « Léa Durand » for same name + birth date and `[]` for a stranger; `complete` fills an empty `mobile`, keeps a different `email` unless `'email'` in `$replace`, then replaces it; `complete` returns false and changes nothing for a user whose `crm.fiches.update` scope is `own` on someone else's person; `create` stores `address_line1` and `education_level_id`; audit log of `complete` contains `[donnée personnelle]`, never the e-mail.
- [ ] **Step 2: Run** `--filter=TraineesInfoMeetingTest` → FAIL.
- [ ] **Step 3: Implement** the methods above.
- [ ] **Step 4: Run** → PASS; also `--filter=Trainees` (existing tests still pass).
- [ ] **Step 5: Commit** `feat(crm): trainees API to find similar people and complete a record`.

### Task 3: Meetings: visibility, writer, screens

**Files:**
- Create: `InfoMeetings/InfoMeetingWriter.php`, `InfoMeetingController.php`, `InfoMeetingPresenter.php`
- Modify: `tms/app/Modules/Admissions/AdmissionsVisibility.php`, `AdmissionsServiceProvider.php` (`Route::bind('infoMeeting', …)`), `tms/routes/admissions.php`
- Create: `tms/resources/js/pages/admissions/info-meetings/index.tsx`, `form.tsx`, `show.tsx`; Modify `resources/js/pages/admissions/candidatures/index.tsx` (tabs « Candidatures » / « Infos collectives »)
- Test: `tms/tests/Feature/Admissions/InfoMeetings/InfoMeetingScreensTest.php`

**Interfaces:**
- Consumes: Task 1 models; `Trainings::options` / `find` (catalogue), `UserDas::ids`.
- Produces:
  - `AdmissionsVisibility::infoMeetings(Builder $q, User $u, string $permission = Permissions::CANDIDATURES_VIEW): Builder` and `allowsInfoMeeting(User, string $permission, InfoMeeting): bool` — same scope match as `candidatures()` (own = responsible or creator; das = `das_id` in `UserDas::ids`).
  - `Route::bind('infoMeeting')`: 404 outside view scope; trashed only with `CANDIDATURES_DELETE` scope.
  - `InfoMeetingWriter::create(array $data, User $by): InfoMeeting`, `update(InfoMeeting $m, array $data, User $by): InfoMeeting`, `trash(InfoMeeting $m, User $by): void`. Fields: `title` (required, ≤150), `starts_at`/`ends_at` (required, `Y-m-d H:i` Paris, end > start, same day), `location` (≤200), `das_id` (`allowsDas` with UPDATE), `training_ids` (1..30, each `Trainings::find` active and of `das_id`), `origin_id` (ContactOrigin, nullable; create default = `origin_id` of the latest meeting of the tenant), `responsible_user_id` (`Rules::user`). Errors (French): `das_id` « Le DAS ne change plus : une fiche a déjà été validée. » once a validated entry exists; `training_ids` « Cette formation a été cochée par une fiche reçue : elle ne peut plus être retirée. »
  - Routes under `admissions/infos-collectives`, names `admissions.info-meetings.*`: `GET /` index (view), `GET create`, `POST /`, `GET {infoMeeting}` show, `GET {infoMeeting}/edit`, `PUT {infoMeeting}`, `DELETE {infoMeeting}` (delete right).
  - Index props: `meetings` (paginated 25: id, title, day, location, das label, responsible, counts `pending|validated|discarded`), filter `when=upcoming|past` (default upcoming, by Paris day).

- [ ] **Step 1: Write failing tests**: a `das`-scoped user sees only meetings of his DAS and gets 404 on another; creating with a training of another DAS → error on `training_ids.0`; origin defaults to the previous meeting's; update DAS refused after a validated entry; removing a ticked training refused; delete needs `admissions.candidatures.delete`; audit row `info_meeting` created.
- [ ] **Step 2: Run** `--filter=InfoMeetingScreensTest` → FAIL.
- [ ] **Step 3: Implement** writer, visibility, bind, controller, routes, pages (index with tab, form, show skeleton: header, details, empty review list).
- [ ] **Step 4: Run** tests → PASS; front lint/types/build.
- [ ] **Step 5: Commit** `feat(admissions): info meetings list and form`.

### Task 4: QR link and public form

**Files:**
- Create: `InfoMeetings/InfoMeetingLink.php`, `EntryForm.php`, `InfoMeetingEntries.php`, `PublicInfoMeetingController.php`, `InfoMeetingLinkController.php`
- Modify: `tms/routes/admissions.php`, `tms/app/Providers/RateLimitServiceProvider.php`
- Create: `tms/resources/js/pages/public/info-meeting.tsx`, `tms/resources/js/components/admissions/info-meeting-entry-form.tsx` (shared by public page and « Ajouter une personne »), QR block in `show.tsx`
- Test: `tms/tests/Feature/Admissions/InfoMeetings/InfoMeetingPublicTest.php`

**Interfaces:**
- Consumes: Task 1, Task 3 bind; `SlotQr::svg(string $url)` style QR (bacon, SVG); `CustomFieldDefinitions::active(CustomFieldValues::ENTITY)`, `CustomFieldValues::validate(entity, values, sensitive: false)`.
- Produces:
  - `InfoMeetingLink::open(InfoMeeting $m, User $by): string` (new 40-char `[A-Za-z0-9]` token, stores sha256 + encrypted, clears `link_closed_at`; `UserFacingHttpException` 409 « Le lien ne s'ouvre que le jour de l'info collective. » if today (Paris) ≠ `$m->day()`); `close(InfoMeeting $m): void`; `static findByToken(string $token): ?InfoMeeting` (null if unknown, closed, trashed, or today ≠ day); `static url(string $token): string` = `url('/info-collective/'.$token)`; `current(InfoMeeting $m): ?string` (decrypted token if open today).
  - `EntryForm::fields(InfoMeeting $m): array` — props: `trainings` (id, title), `situations`, `levels` (active reference options), `custom_fields` (active, excluding `File` and `type->sensitive()`), `civilities`.
  - `EntryForm::validate(InfoMeeting $m, array $input): array` — rules of spec § 5.3 (required: first_name, last_name, birth_date (past, after 1900), mobile, email, postal_code, city, professional_situation_id, education_level_id, `training_ids` min 1 subset of `$m->trainingIds()`, `consent` accepted; optional: civility, address_line1/2, last_diploma ≤255, france_travail_id ≤30, `custom_values` via `CustomFieldValues::validate(..., false)`); returns the clean array without `consent`.
  - `InfoMeetingEntries::submit(InfoMeeting $m, array $clean, string $source, ?User $by): InfoMeetingEntry` — locks the meeting row, refuses beyond `MAX = 200` (`UserFacingHttpException` 409 « Le nombre de fiches est atteint, adressez-vous à l'animateur. »), stores `data`, `consent_at`, `submitted_at`, `entered_by`.
  - Public routes (no auth), `info-collective/{token}` where token `[A-Za-z0-9]{40}`: `GET` (throttle `info-meeting-public` 240/min) → Inertia `public/info-meeting` with `state` `open|invalid`, organisme name, title, day label, `EntryForm::fields`; `POST` (throttle `info-meeting-public-post` 60/min) → redirect back with flash `submitted`; limiter keys `info-meeting:'.sha256(token).'|'.ip` in `RateLimitServiceProvider`.
  - Staff routes: `POST {infoMeeting}/link` (open; returns `{url, svg}`), `DELETE {infoMeeting}/link` (close), both UPDATE right.

- [ ] **Step 1: Write failing tests**: GET on the meeting day shows title and trainings but no other entry name; same 404/`invalid` for unknown token, other day, after close, old token after reopen, trashed meeting (Review Focus 5); POST creates a `pending` `public` entry with encrypted data and no IP stored; missing consent → error `consent`; training not of the meeting → error `training_ids.0`; NIR and file custom fields absent from props and ignored if posted; 201st entry → 409 message; 20 POSTs in a row from one IP succeed (Review Focus 1); `open` on another day → 409 message.
- [ ] **Step 2: Run** `--filter=InfoMeetingPublicTest` → FAIL.
- [ ] **Step 3: Implement** link, form, entries, controllers, limiters, public page (one column, large inputs, native date picker, thank-you state with « Remplir une autre fiche »), QR full-screen dialog on show page with « Fermer le lien » / « Rouvrir ».
- [ ] **Step 4: Run** → PASS; front checks.
- [ ] **Step 5: Commit** `feat(admissions): info meeting QR link and public form`.

### Task 5: Review: validate, discard, staff entry

**Files:**
- Create: `InfoMeetings/EntryReview.php`, `EntryReviewController.php`
- Modify: `tms/routes/admissions.php`, `show.tsx` (review list, per-entry dialog with similar people and differences, « Ajouter une personne », « Valider toutes les fiches sans personne semblable », counters § 5.5)
- Test: `tms/tests/Feature/Admissions/InfoMeetings/EntryReviewTest.php`

**Interfaces:**
- Consumes: Task 2 (`similar`, `comparable`, `complete`, `create`, `addDas`), Task 4 (`EntryForm::validate`, `InfoMeetingEntries::submit`), `CandidatureWriter::create(array, User)`.
- Produces:
  - `EntryReview::preview(InfoMeetingEntry $e, ?string $personId, User $by): array{similar: list<array>, differences: list<array{field: string, label: string, crm: ?string, entry: ?string}>, can_update_person: bool}` — differences only for COMPARABLE fields both non-empty and different (reference ids shown by label).
  - `EntryReview::validate(InfoMeetingEntry $e, array $choice, User $by): InfoMeetingEntry` — `$choice`: `person_id` (uuid or null = create), `replace` (list of COMPARABLE keys), `data` (optional corrected fields, re-validated by `EntryForm::validate`). One transaction, `lockForUpdate` on the entry; 409 if not `pending` or meeting trashed. Create: `Trainees::create([...fields, 'is_individual' => true, 'das_ids' => [$m->das_id], 'confirm_duplicate' => true])`. Existing: `complete(...)` then `addDas`. Then per training id: skip if `Trainings::find` null (line « formation retirée du catalogue ») or the person has a candidature for it not `rejected`/`withdrawn`; else `CandidatureWriter::create(['person_id', 'training_id', 'das_id', 'origin_id', 'responsible_user_id' => $m->responsible_user_id ?? $by->id, 'france_travail_id', 'last_diploma', 'custom_values', 'education_level_id', 'professional_situation_id'], $by)` (profile written only when creating the person or when the key is in `replace`). Reference ids no longer active → null (Review Focus 3). Sets `status=validated`, `person_id`, `candidature_ids`, `reviewed_*`, `data = null`. Returns entry with a transient `notes: list<string>` for the UI.
  - `EntryReview::discard(InfoMeetingEntry $e, ?string $reason, User $by): void` (≤300 chars; 409 if not pending).
  - `EntryReview::validateAllWithoutSimilar(InfoMeeting $m, User $by): int` — each pending entry with `similar() === []` validated as « create », one transaction per entry.
  - `EntryReview::addByStaff(InfoMeeting $m, array $input, array $choice, User $by): InfoMeetingEntry` — `submit(..., STAFF, $by)` then `validate(...)` in one transaction (spec § 5.2: validated in the same gesture).
  - Routes (UPDATE right, meeting bind + entry must belong to it, else 404): `GET {infoMeeting}/entries/{entry}/preview?person_id=`, `POST {infoMeeting}/entries/{entry}/validate`, `POST {infoMeeting}/entries/{entry}/discard`, `POST {infoMeeting}/entries/validate-all`, `POST {infoMeeting}/entries` (staff add).

- [ ] **Step 1: Write failing tests**: public entries stay pending until validated (Review Focus 2); validate « create » makes a particulier person with address, DAS linked, two candidatures « Identifié » for two ticked trainings with origin, responsible, custom values; validate onto an existing person fills blanks, keeps a different e-mail, replaces it when `replace=['email']`, and skips the training for which an open candidature exists (note returned); user without `crm.fiches.update` on the person → candidatures created, person unchanged, `can_update_person=false` in preview; entry `data` null after validation; second validate → 409; discard keeps no candidature; validate-all skips entries with a similar person; deactivated situation → candidature created, profile field null (Review Focus 3); trashed training → skipped with note (Review Focus 4); staff add creates a `staff` entry already validated.
- [ ] **Step 2: Run** `--filter=EntryReviewTest` → FAIL.
- [ ] **Step 3: Implement** review service, controller, routes, UI (polling the list every 10 s while the link is open via Inertia `router.reload({ only: ['entries','counts'] })`).
- [ ] **Step 4: Run** → PASS; front checks.
- [ ] **Step 5: Commit** `feat(admissions): review info meeting entries into candidatures`.

### Task 6: To-do, purge, merge, trash, guide, demo, docs

**Files:**
- Modify: `Admissions/Todo/AdmissionsTodo.php`, `Admissions/Gdpr/PurgeStaleCandidatures.php` (or a sibling `PurgeInfoMeetingEntries` called by `tms:admissions:purge`), `Admissions/Crm/CandidatureLinks.php` (merge repoints `info_meeting_entries.person_id`), `Admissions/Trash/AdmissionsTrash.php`, `AdmissionsRestorer.php`, guide sections file used by `AdmissionsServiceProvider` (+ `tms/resources/guide/<chapitre>/infos-collectives.md`), `Admissions/Demo/AdmissionsDemo.php`, `tms/docs/admissions.md` (new § « Infos collectives »), `tms/docs/admin.md` if needed, `CHANGELOG.md` (« Non publié »)
- Test: `tms/tests/Feature/Admissions/InfoMeetings/InfoMeetingLifecycleTest.php`

**Interfaces:**
- Consumes: Tasks 1–5.
- Produces:
  - Todo source `admissions.info_meeting_entries`, label « Fiches d'info collective à vérifier », permission `CANDIDATURES_UPDATE`, count = pending entries of non-trashed meetings within `infoMeetings(..., CANDIDATURES_UPDATE)`, link `/admissions/infos-collectives?when=past`.
  - Purge: delete entries `pending|discarded` whose meeting `starts_at` < now − 3 months (Paris), meeting trashed or not; returns count, journal like the existing purge.
  - Trash source `admissions.info_meeting` (« Info collective »), restore via `AdmissionsRestorer::infoMeeting(string $id): string` (url of the meeting).
  - Guide section key `admissions.info_meetings`, `requires: [Permissions::CANDIDATURES_UPDATE]`, all scopes.

- [ ] **Step 1: Write failing tests**: todo count respects DAS scope and ignores trashed meetings; purge deletes a 4-month-old pending and discarded entry, keeps validated ones and a 2-month-old pending; merging two people repoints `person_id`; trash then restore via `AdmissionsRestorer`; `UserGuideCoverageTest` still passes; demo seed idempotent (`tms:demo:seed` twice).
- [ ] **Step 2: Run** `--filter=InfoMeetingLifecycleTest` → FAIL.
- [ ] **Step 3: Implement** the registrations, purge, docs, guide, demo, changelog.
- [ ] **Step 4: Run** full Admissions + Arch + Guide tests, pint, phpstan → PASS.
- [ ] **Step 5: Commit** `feat(admissions): info meetings to-do, purge, trash, guide and docs`.
