# « Mes apprenants » du formateur Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give a trainer a « Mes apprenants » list and a trainer-mode « Suivi » page for the trainees of the sessions where he teaches, without widening « Consulter les sessions ».

**Architecture:** A new service `Sessions\Trainers\MyLearners` decides access (user linked to a trainer, holding `sessions.seances.view`, trainer of at least one non-cancelled séance of the enrolment's session) and builds the list in a fixed number of queries. `TraineeFollowUp::forEnrolment` and `IndividualAgenda::of` gain an optional trainer mode: all attendance readable, recording only on his séances, no reasons, no e-mail, no manager actions. A controller serves `/mes-apprenants` and `/mes-apprenants/{enrolment}`, reusing the `enrolment-follow-up` page.

**Tech Stack:** Laravel 12 / PHP 8.4, PostgreSQL 17 (RLS), Inertia + React 19 / TypeScript, Pest.

**Spec:** `docs/superpowers/specs/2026-12-01-mes-apprenants-design.md`

## Global Constraints

- Branch `claude/mes-apprenants`, worktree `.claude/worktrees/mes-apprenants` ; tests via skill `tms-worktree-tests` (targeted filters only, never two Pest suites at once ; copy `public/build` once for page tests).
- French UI and messages ; Paris days ; design system tokens and existing shadcn components only.
- Module Sessions only ; CRM through `Crm\Public\Fiches` ; no role name tested in business code ; no new permission.
- Never sent to a trainer-mode page: `planning_enrolment_id`, `email`, adjustment `reason`, `adaptation_needs`, `notes`, prices, dossier link, catch-up actions (`can_confirm`, `can_send_link`).
- 404 (same response) for: user not linked to a trainer, user without `sessions.seances.view`, enrolment cancelled or waitlisted, session in the trash, session without any non-cancelled séance of his.
- Recording allowed only on his own séances (`seance.trainer_id` = his trainer), past, not cancelled, month not closed, and only if he holds `sessions.attendance.manage` (any scope) ; it goes through the existing `seances/{seance}/attendance` endpoints (unchanged).
- Bounded queries (skill `tms-query-budget`): list page = fixed count whatever the number of rows.
- TDD ; commits in English, conventional ; CHANGELOG under `## [Non publié]`.

## Review Focus

1. A trainer whose only séance in the session is cancelled → 404 on the Suivi and no row in the list.
2. A trainer opening the Suivi of a trainee also holding the session-view right elsewhere (manager who teaches) → trainer mode still applies on `/mes-apprenants/...` (no reasons, no e-mail), while `/sessions/.../suivi` stays as today.
3. A séance of another trainer in the past with an open month → attendance visible, `can_record` false.
4. A trainee exempted from one of his séances (individual planning) → row shown as exempted, no reason, no recording.
5. Trainer with `sessions.seances.view` but without `sessions.attendance.manage` → read only everywhere (`can_record` false on all rows).

---

### Task 1: `MyLearners` service (access and list)

**Files:**
- Create: `tms/app/Modules/Sessions/Trainers/MyLearners.php`
- Test: `tms/tests/Feature/Sessions/MyLearnersTest.php`

**Interfaces:**
- Produces:
  - `MyLearners::trainerOf(User $user): ?Trainer` — `Trainers::forUser($user)` when `$user->can(Permissions::SEANCES_VIEW)`, else null.
  - `MyLearners::enrolment(User $user, string $enrolmentId): ?Enrolment` — the enrolment when open to him (rules of Global Constraints), else null (also for a non-UUID id).
  - `MyLearners::rows(User $user, string $filter, ?string $search, int $page): array{rows: list<array>, total: int}` — `$filter` ∈ `current|upcoming|ended` (unknown → `current`) ; 50 rows per page ; row keys: `enrolment_id`, `trainee` (label), `session` (`label`, `starts_on`, `ends_on`), `next_seance` (`date`, `starts_at`, `ends_at` of his next non-cancelled séance of the session from now, or null), `hours` (`realised_minutes`, `planned_minutes`), `booklet_href` (null unless `BookletView`/`BookletAccess` would open it for this user), `suivi_href` = `/mes-apprenants/{enrolment_id}`.
  - Filter rules (Paris days): `current` = session `starts_on` ≤ today ≤ `ends_on` ; `upcoming` = `starts_on` > today ; `ended` = `ends_on` < today and ≥ today − 90 days. Sort: next séance date/time (nulls last), then trainee label. Search: trainee name (case and accents ignored, through `Fiches`).

- [ ] **Step 1: Write the failing tests** — in `MyLearnersTest.php`:
  - `it('opens an enrolment of a session where he teaches')` → `enrolment()` returns it.
  - `it('refuses an enrolment when his only séance there is cancelled')` → null.
  - `it('refuses a cancelled or waitlisted enrolment')` → null for both.
  - `it('refuses a user without a trainer or without the séances right')` → `trainerOf` null, `enrolment` null.
  - `it('refuses a session in the trash')` → null.
  - `it('lists current, upcoming and recently ended learners')` → three sessions (current, upcoming, ended 30 days ago) + one ended 120 days ago: each filter returns its row, the 120-day one never.
  - `it('gives his next séance, not another trainer\'s')` → `next_seance.date` = his.
  - `it('searches by trainee name ignoring accents')` → `'helene'` finds « Hélène ».
  - `it('lists a page in a fixed number of queries')` → query count with 3 rows equals count with 12 rows.
- [ ] **Step 2: Run to verify they fail** — `--filter=MyLearnersTest` ; Expected: FAIL (class not found).
- [ ] **Step 3: Implement `MyLearners`** — séances of his trainer (`status` not cancelled) give the session ids ; enrolments of those sessions (not cancelled/waitlisted, session not trashed) ; labels in one `Fiches::personLabels` call ; hours with the grouped reader already used for lists (`RealisedHours` / planned hours: add a grouped variant only if none exists) ; booklet link with the existing booklet access check, grouped.
- [ ] **Step 4: Run tests** — `--filter=MyLearnersTest` ; Expected: PASS.
- [ ] **Step 5: Commit** — `feat(sessions): MyLearners service for a trainer's trainees`

### Task 2: Trainer mode of the follow-up and agenda

**Files:**
- Modify: `tms/app/Modules/Sessions/Attendance/TraineeFollowUp.php`
- Modify: `tms/app/Modules/Sessions/Planning/IndividualAgenda.php`
- Test: `tms/tests/Feature/Sessions/TrainerFollowUpModeTest.php`

**Interfaces:**
- Consumes: `MyLearners::trainerOf`.
- Produces:
  - `TraineeFollowUp::forEnrolment(Enrolment $enrolment, User $user, ?Trainer $asTrainer = null): ?array` — with `$asTrainer`: skip the `SessionsVisibility::sessions` check (access already decided by `MyLearners::enrolment`), attendance and hours and signatures readable, `can_record` true only when `seance.trainer_id === $asTrainer->id`, past, not cancelled, month open and `$user->can(Permissions::ATTENDANCE_MANAGE)` ; no `planning_enrolment_id`, no `email`, signatures without manager actions ; `session.href` = null.
  - `IndividualAgenda::of(Enrolment $enrolment, PlanningPeriod $period, User $user, ?Trainer $asTrainer = null): array` — with `$asTrainer`: attendance readable, `$canEdit` false (no reason, no change actions).
  - Without `$asTrainer`, output unchanged (existing tests stay green).

- [ ] **Step 1: Write the failing tests** — `TrainerFollowUpModeTest.php` (Review Focus 3, 4, 5 included):
  - `it('shows every attendance to the trainer, recording only his séances')` → own past séance `can_record` true, other trainer's past séance has `attendance` and `can_record` false.
  - `it('never records on a closed month or a cancelled séance')`.
  - `it('is read only without the attendance right')` → every `can_record` false.
  - `it('never sends e-mail, planning id or reasons')` → keys `email`, `planning_enrolment_id` absent ; agenda exempted row `reason` null.
  - `it('keeps the manager follow-up unchanged')` → call without `$asTrainer` equals the current output for a manager.
- [ ] **Step 2: Run to verify they fail** — `--filter=TrainerFollowUpModeTest` ; Expected: FAIL.
- [ ] **Step 3: Implement the optional parameter** in both classes.
- [ ] **Step 4: Run** `--filter='TrainerFollowUpModeTest|EnrolmentFollowUpPageTest|IndividualPlanningReadersTest|AdmissionFollowUpTest'` ; Expected: PASS.
- [ ] **Step 5: Commit** — `feat(sessions): trainer mode of a trainee's follow-up`

### Task 3: Pages, routes and menu

**Files:**
- Create: `tms/app/Modules/Sessions/Trainers/MyLearnersController.php`
- Modify: `tms/routes/sessions.php` (group `auth`, prefix `mes-apprenants`, names `my-learners.index`, `my-learners.show`)
- Modify: `tms/app/Http/Middleware/HandleInertiaRequests.php` (prop `auth.my_learners` = `MyLearners::trainerOf($user) !== null`, reusing the trainer already looked up)
- Create: `tms/resources/js/pages/sessions/my-learners.tsx`
- Modify: `tms/resources/js/pages/sessions/sessions/enrolment-follow-up.tsx` (optional prop `breadcrumbs`; session link hidden when `session.href` null)
- Modify: `tms/resources/js/components/app-sidebar.tsx`, `tms/resources/js/types/index.ts` (entry « Mes apprenants », icon `Users`, after « Mon planning », shown when `auth.my_learners`, also in the `trainer_only` menu)
- Test: `tms/tests/Feature/Sessions/MyLearnersPageTest.php`

**Interfaces:**
- Consumes: `MyLearners::rows`, `MyLearners::enrolment`, `MyLearners::trainerOf`, trainer-mode `TraineeFollowUp::forEnrolment` / `IndividualAgenda::of`, `BookletView::for`.
- Produces: `GET /mes-apprenants?filtre=en-cours|a-venir|terminees&q=&page=` → Inertia `sessions/my-learners` (`rows`, `total`, `filter`, `search`) ; `GET /mes-apprenants/{enrolment}` → Inertia `sessions/sessions/enrolment-follow-up` with `back` = `/mes-apprenants`, `breadcrumbs` = Mes apprenants › Suivi de …, `follow_up`, `agenda` (lazy), `booklet` (lazy, `?partie=`) ; 404 per Global Constraints.

- [ ] **Step 1: Write the failing tests** — `MyLearnersPageTest.php`:
  - `it('lists his learners for a pure trainer')` → 200, component `sessions/my-learners`, one row.
  - `it('answers 404 without a trainer link or right')`.
  - `it('opens the trainer follow-up and 404s outside his sessions')` (Review Focus 1).
  - `it('serves the trainer mode to a manager who teaches')` (Review Focus 2) → props have no `email`, no `planning_enrolment_id`.
  - `it('shares my_learners in the menu props')`.
  - `it('records attendance of his séance from the follow-up')` → POST `seances/{his}/attendance` 200, another trainer's séance 404/403 as today.
- [ ] **Step 2: Run to verify they fail** — `--filter=MyLearnersPageTest` ; Expected: FAIL.
- [ ] **Step 3: Implement controller, routes, prop, pages and menu.** List page: filter tabs (En cours / À venir / Terminées), search field, table (cards under 640px) with trainee, session and dates, next séance, hours « 12 h 30 / 35 h », buttons Suivi and Livret ; empty state « Aucun apprenant pour le moment. ».
- [ ] **Step 4: Run** `--filter='MyLearnersPageTest|EnrolmentFollowUpPageTest|PlanningPagesTest'` and front `npm run lint && npm run types && npm run build` (worktree mounted) ; Expected: PASS.
- [ ] **Step 5: Commit** — `feat(sessions): « Mes apprenants » pages for trainers`

### Task 4: Documentation

**Files:**
- Modify: `tms/docs/sessions.md` (new § « Mes apprenants (formateur) »), `tms/docs/admin.md` (§ 10 note: no new right, follows the séances right), `tms/CHANGELOG.md` (`## [Non publié]`, Ajouté), `CLAUDE.md` (one bullet under « Module Sessions » : `MyLearners` decides access, trainer mode of `TraineeFollowUp`/`IndividualAgenda`, never `sessions.sessions.view`).

- [ ] **Step 1: Write the docs** in French, user wording.
- [ ] **Step 2: Run** pint on changed PHP and `--filter='ModuleBoundariesArchTest|MyLearners'` ; Expected: PASS.
- [ ] **Step 3: Commit** — `docs(sessions): Mes apprenants`
