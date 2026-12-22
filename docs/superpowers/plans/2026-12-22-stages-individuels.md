# Stages individuels : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Donner à un stagiaire d'une session des stages en plus (dates, entreprise, tuteur), propres à lui seul, depuis la fenêtre « Stage de [stagiaire] ».

**Architecture:** `placement_periods.enrolment_id` nullable : `null` = période commune, sinon stage individuel. Les lecteurs de groupe ne prennent que les périodes communes ; les lecteurs par stagiaire prennent les communes plus les stages individuels de **son** inscription. Le livret, indexé par `placement_period_id`, marche sans changement.

**Tech Stack:** Laravel 12, PostgreSQL RLS, Pest, Inertia React TS, Tailwind/shadcn.

**Spec:** `docs/superpowers/specs/2026-12-22-stages-individuels-design.md`

## Global Constraints

- Interface et messages en français ; dates affichées en français (`Conflicts::french`).
- Toute écriture d'un stage appelle `SessionEnd::settle` sous verrou de la session (comme `PlacementPeriods::save`).
- Migration numérotée après la dernière : `2027_02_28_000060_add_enrolment_to_placement_periods.php`, jouée par `--database=pgsql_owner`.
- Aucun test sur un nom de rôle ; droit `sessions.seances.manage` par `SeanceController::authorizeManage`.
- DESIGN.md : tokens et composants existants, cibles `min-h-11`, pas de `font-medium`, pas de majuscules espacées.
- Tests ciblés seulement, une seule suite Pest à la fois sur `tms_test` (skill `tms-worktree-tests`).
- Commits en anglais, conventionnels, terminés par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. Inscription annulée ou passée en liste d'attente après la création de son stage : le stage disparaît des écrans de groupe et de `rows()`, il ne bloque rien et il reste supprimable. Test : Task 4.
2. Deux stagiaires de la même session, l'un avec un stage individuel : l'autre ne voit ce stage ni dans son planning individuel, ni dans son livret, ni dans sa page de suivi. Test : Task 3.
3. Session sans période commune et avec un seul stage individuel : le livret de stage ne s'ouvre que pour ce stagiaire (`BookletProfile`). Test : Task 3.
4. Stage individuel sur une session annulée : 409, comme les périodes communes. Test : Task 1.
5. URL d'un stage individuel avec une inscription d'une autre session : 404. Test : Task 1.

---

### Task 1: Données, écriture et routes du stage individuel

**Files:**
- Create: `tms/database/migrations/2027_02_28_000060_add_enrolment_to_placement_periods.php`
- Modify: `tms/app/Modules/Sessions/Planning/PlacementPeriod.php` (fillable, `@property ?string $enrolment_id`, scopes)
- Modify: `tms/app/Modules/Sessions/Planning/PlacementPeriods.php`
- Modify: `tms/app/Modules/Sessions/Planning/PlacementController.php`, `tms/routes/sessions.php`
- Modify: `tms/docs/data-dictionary.md`
- Test: `tms/tests/Feature/Sessions/IndividualPlacementsTest.php` (même `beforeEach` et `require_once` que `PlacementPeriodsTest.php`)

**Interfaces:**
- Produces:
  - `PlacementPeriod::scopeCommon(Builder $q): void` (`whereNull('enrolment_id')`) ;
  - `PlacementPeriod::scopeVisibleTo(Builder $q, string $enrolmentId): void` (`enrolment_id is null or = $enrolmentId`) ;
  - `PlacementPeriod::isIndividual(): bool`.
- Produces: `PlacementPeriods::saveIndividual(TrainingSession $session, Enrolment $enrolment, array $data, ?PlacementPeriod $period = null): PlacementPeriod`. Clés de `$data` : `starts_on`, `ends_on`, `label`, `organisation_id`, `tutor_person_id`.
- Produces: `PlacementPeriods::exemptIndividual(PlacementPeriod $period): int`.
- Produces: constante `PlacementPeriods::INDIVIDUAL = 'Ce stage est propre à un stagiaire : modifiez-le depuis sa fenêtre de stage.'`.
- Routes, dans le groupe des routes `placements` :
  - `POST {trainingSession}/inscriptions/{enrolment}/stages` → `placements.individual.store` ;
  - `PUT {trainingSession}/stages/{placementPeriod}` → `placements.individual.update` ;
  - `POST {trainingSession}/stages/{placementPeriod}/exempt-seances` → `placements.individual.exempt-seances` ;
  - la suppression reprend `placements.destroy`.

- [ ] **Step 1: Write the failing tests**

```php
it('gives one trainee an extra placement with its own entreprise and tutor', function () {
    // plSession, two enrolments Durand/Petit, Organisation « Brasserie du Port », a tutor person
    // POST /sessions/{s}/inscriptions/{durand}/stages ['label' => 'Stage 2', 'starts_on' => '2026-10-05', 'ends_on' => '2026-10-09', 'organisation_id' => $host->id, 'tutor_person_id' => $tutor->id]
    // assertSessionHas('status', 'Stage ajouté.')
    $p = PlacementPeriod::query()->sole();
    expect($p->enrolment_id)->toBe($durand->id)
        ->and($p->hosts()->sole()->organisation_id)->toBe($host->id)
        ->and($p->hosts()->sole()->starts_on)->toBeNull();
    // PUT /sessions/{s}/stages/{p} changes dates → 'Stage enregistré.' ; DELETE placements.destroy → gone
});

it('validates an extra placement like a period and its host like a placement', function () {
    // empty → 'Indiquez la date de début.', 'Indiquez la date de fin.', "Indiquez l'intitulé du stage."
    // starts_on before session → 'Le stage ne peut pas précéder le début de la session (01/09/2026).'
    // unknown organisation_id uuid → 'Entreprise introuvable.' ; unknown tutor → 'Personne introuvable.'
});

it('refuses an extra placement for an enrolment of another session (404), cancelled or waitlisted (422)', function () {
    // other session enrolment → assertNotFound
    // cancelled enrolment → assertSessionHasErrors(['enrolment' => 'Ce stagiaire n\'est plus inscrit à la session.'])
});

it('changes no extra placement of a cancelled session (409)', function () {});

it('keeps an extra placement off the common placement routes (409)', function () {
    // PUT placements.update, PUT placements.hosts.update, POST placements.cancel-seances on an individual period
    // → 409 with PlacementPeriods::INDIVIDUAL
});

it('exempts only its trainee from the séances during an extra placement', function () {
    // two séances in the stage dates ; POST stages/{p}/exempt-seances
    // → EnrolmentAdjustment exempt_seance ×2 for Durand, none for Petit ; status 'Durand Léa dispensé de 2 séances pendant son stage.'
});

it('moves the session end when an extra placement goes beyond it', function () {
    // stage ending after ends_on → session ends_on = stage ends_on (SessionEnd::settle)
});
```

- [ ] **Step 2: Run them to see them fail**

Run: `docker compose exec app php artisan test --filter=IndividualPlacementsTest`
Expected: FAIL (route 404 / column missing).

- [ ] **Step 3: Migration, model and service**

- Migration : `$table->foreignUuid('enrolment_id')->nullable()->after('training_session_id')->constrained('enrolments')->cascadeOnDelete(); $table->index('enrolment_id');`.
- `saveIndividual` :
  - vérifie que l'inscription est de la session (sinon 404 côté contrôleur) et n'est ni `Cancelled` ni `Waitlisted` (sinon `ValidationException` sur la clé `enrolment`) ;
  - valide les dates et l'intitulé avec les mêmes règles et les mêmes messages que `save`, et l'entreprise et le tuteur avec les mêmes règles que `setHost` (factoriser ces deux validateurs en méthodes privées, sans changer leurs messages) ;
  - dans une transaction : session `lockForUpdate`, période (avec `enrolment_id`) puis son hôte (`starts_on`/`ends_on` nuls). `assertTutorUnsigned` s'applique si l'entreprise ou le tuteur changent. `SessionEnd::settle`.
- `save`, `setHost`, `removeHost`, `cancelSeancesDuring`, `exemptOwnDates` : 409 `INDIVIDUAL` sur une période individuelle.
- `exemptIndividual` : `IndividualPlanningWriter::exemptRange($enrolment, starts, ends, 'Stage : '.$label)->done`.
- Contrôleur : `storeIndividual`, `updateIndividual` (avec `assertOf` et `abort_unless($period->isIndividual(), 404)`), `exemptIndividual`. Messages : « Stage ajouté. », « Stage enregistré. », « {nom} dispensé de N séance(s) pendant son stage. » (même forme que `exemptSeances`).
- `data-dictionary.md` : ligne `enrolment_id` de `placement_periods`.

- [ ] **Step 4: Migrate and run tests**

Run: `docker compose exec app php artisan migrate --database=pgsql_owner && docker compose exec app php artisan test --filter='IndividualPlacementsTest|PlacementPeriodsTest'`
Expected: PASS.

- [ ] **Step 5: Commit** — `feat(sessions): individual placement periods for one trainee`

---

### Task 2: Lecteurs de groupe et alertes

**Files:**
- Modify:
  - `tms/app/Modules/Sessions/Planning/SeanceGenerator.php:36` ;
  - `PlacementPeriods::seancesDuring` ;
  - `QuotePlanning.php:112` ;
  - `SeanceRows.php:83` ;
  - `ConflictContext.php` (chargement l.86 et `placementsOf`).
- Test: `tms/tests/Feature/Sessions/IndividualPlacementsTest.php`

**Interfaces:**
- Consumes: `PlacementPeriod::common()`, `isIndividual()` (Task 1).

- [ ] **Step 1: Write the failing tests**

```php
it('never skips the group séances on the days of an extra placement when generating', function () {
    // individual stage 2026-09-21..25 ; generator preview Mon..Fri weekly → those days offered as slots
});
it('never offers to cancel group séances for an extra placement and keeps it off the quote planning', function () {
    // PlacementPeriods::seancesDuring($individual) → empty ; QuotePlanning placements → [] ; SeanceRows placement_days has no key for it
});
it('alerts only about its trainee on a séance during an extra placement', function () {
    // Conflicts on a séance 2026-09-22 → contains 'Stage de Durand Léa le 22/09/2026 (« Stage 2 ») : absence prévue à cette séance.'
    // and no 'tombe pendant le stage'
});
```

- [ ] **Step 2: Run, expect FAIL.** `--filter=IndividualPlacementsTest`

- [ ] **Step 3: Implement**
  - Générateur, `QuotePlanning`, `SeanceRows` : ajouter `->common()`.
  - `seancesDuring` : collection vide pour un stage individuel.
  - `ConflictContext` :
    - inclure un stage individuel si ses dates touchent l'intervalle ;
    - dans `placementsOf`, le traiter comme un hôte à dates propres (son inscription, les dates de la période, le même message) ;
    - pas d'alerte de groupe ;
    - le décompte « de N stagiaires » d'une période commune reste inchangé.

- [ ] **Step 4: Run** `--filter='IndividualPlacementsTest|SeanceGeneratorTest|ConflictsTest|PlanningPagesTest'`. Expected: PASS.

- [ ] **Step 5: Commit** — `feat(sessions): group readers ignore individual placements`

---

### Task 3: Lecteurs par stagiaire et livret

**Files:**
- Modify:
  - `IndividualAgenda.php:177`, `TraineePlanning.php:44`, `Public/Admission.php:268` ;
  - `Booklets/PlacementPages.php:98-160`, `Booklets/BookletProfile.php:87`, `Summary/SessionChecklist.php:81,270`.
- Test: `tms/tests/Feature/Sessions/IndividualPlacementsTest.php`

**Interfaces:**
- Consumes: `PlacementPeriod::visibleTo(string $enrolmentId)` (Task 1).

- [ ] **Step 1: Write the failing tests**

```php
it('shows an extra placement in its trainee planning and booklet only', function () {
    // Durand has individual stage, Petit not ; IndividualAgenda / TraineePlanning for Petit → no 'Stage 2' ;
    // PlacementPages for Durand → periods [common…, Stage 2 with host+tutor] ; for Petit → no Stage 2
});
it('opens the placement booklet only for the trainee of an extra placement when the session has no common one', function () {
    // BookletProfile parts: Durand has 'placement', Petit not
});
it('counts an extra placement without entreprise in the session checklist of its trainee only', function () {});
```

- [ ] **Step 2: Run, expect FAIL.**

- [ ] **Step 3: Implement**
  - Lecteurs par inscription : `->visibleTo($enrolment->id)` ou, en lot, filtrer `fn ($p) => $p->enrolment_id === null || $p->enrolment_id === $e->id`.
  - `PlacementPages` : saute la paire (période, clé) dont la période est individuelle et n'appartient pas à l'inscription de la clé. Une page déjà saisie reste listée, comme aujourd'hui.
  - `BookletProfile` : la partie stage vaut pour une inscription d'une session qui a une période commune, ou si cette inscription a un stage individuel.
  - `SessionChecklist` : même filtre par inscription.
  - `BookletPieces`, `PlacementAutomation`, `BookletAccess`, `SessionsTodo` : inchangés. Les pages et les hôtes n'existent que pour le stagiaire concerné ; le vérifier par une lecture du code et l'écrire dans le rapport.

- [ ] **Step 4: Run** `--filter='IndividualPlacementsTest|PlacementPagesTest|PlacementTabTest|PlacementAutomationTest|SessionChecklistTest|PlacementPublicTest'`. Expected: PASS.

- [ ] **Step 5: Commit** — `feat(sessions): individual placements in trainee planning and booklet`

---

### Task 4: `rows()` et écran

**Files:**
- Modify:
  - `PlacementPeriods::rows` ;
  - `tms/resources/js/components/sessions/session-planning.tsx` (fenêtre « Stage de … » ~1393-1470, section `Placements` ~1476-1590, calendrier) ;
  - `PlanningRecap.php` si elle parcourt les stagiaires.
- Test: `tms/tests/Feature/Sessions/IndividualPlacementsTest.php`, `PlanningPagesTest.php` (budget de requêtes)

**Interfaces:**
- Produces: `rows()` renvoie `periods` (communes seulement, forme actuelle ; chaque stagiaire reçoit en plus `extra`) et, pour une session sans période commune, une période sentinelle n'est **pas** créée. À la place, la page reçoit la prop `individual_placements` : `list<{enrolment_id, trainee, extra}>`. Elle liste tous les stagiaires de la session (hors annulés et liste d'attente), `extra` vide ou non, mais seulement quand la session n'a aucune période commune ; sinon elle vaut `[]`.
- Forme d'un élément de `extra` : `{id, label, starts_on, ends_on, host: {id,label,trashed}|null, tutor: {id,label,email}|null, seances_during: int}` (`seances_during` = séances où il est encore attendu, même calcul que `ownSeancesCounts`).

- [ ] **Step 1: Write the failing tests**

```php
it('lists the extra placements of each trainee in the planning tab, cancelled enrolments left out', function () {
    // Inertia prop placements.0.trainees[Durand].extra[0].label === 'Stage 2', seances_during === 2 ;
    // Durand's enrolment cancelled → no extra in props ; DELETE of the stage still works
});
it('lists trainees with only extra placements when the session has no common period', function () {});
it('reads the planning tab in a number of queries independent of the extra placements', function () {
    // tms-query-budget: 1 vs 5 trainees with stages → same query count
});
```

- [ ] **Step 2: Run, expect FAIL.**

- [ ] **Step 3: Implement**
  - Back : un seul chargement des périodes, communes et individuelles ; `ownSeancesCounts` étendu aux stages individuels.
  - Front, fenêtre « Stage de {trainee} » : sous les champs actuels, une liste « Autres stages » (intitulé, dates, entreprise, tuteur, boutons Modifier / Supprimer, et « Dispenser de N séances » si N > 0), puis le bouton « Ajouter une autre période de stage ». Le formulaire reprend les champs de `PlacementDialog` (intitulé, dates) et ceux de l'hôte (entreprise avec recherche et création sur place, tuteur), et poste vers `placements.individual.store` / `.update`.
  - Section Stages : sans période commune, liste les stagiaires de `individual_placements` (même ceux sans stage), avec un bouton « Ajouter un stage » ou « Modifier » par stagiaire qui ouvre la même fenêtre.
  - Calendrier : un stage individuel s'affiche comme des dates propres de stagiaire, pas en jour de stage du groupe.
  - Vérifier dans le navigateur, sur http://localhost:8081 ou sur la pile du worktree : ajout, modification, suppression, et l'alerte sur une séance.

- [ ] **Step 4: Run** `--filter='IndividualPlacementsTest|PlanningPagesTest|PlanningRecapTest'` puis `docker compose run --rm vite sh -c "npm run lint && npm run types && npm run build"`. Expected: PASS, build OK.

- [ ] **Step 5: Commit** — `feat(sessions): add extra placements from the trainee placement dialog`

---

### Task 5: Documentation et contrôles finaux

**Files:**
- Modify:
  - `tms/docs/sessions.md` (section stages) ;
  - `tms/CHANGELOG.md` (« Non publié », Ajouté : « **Stages en plus pour un stagiaire** … ») ;
  - `tms/app/Modules/Sessions/CLAUDE.md` (règle : lecteurs de groupe `PlacementPeriod::common()`, lecteurs par stagiaire `visibleTo`).

- [ ] **Step 1:** écrire la documentation.
- [ ] **Step 2:** `vendor/bin/pint`, `phpstan analyse --memory-limit=1G`, `php artisan test tests/Arch`, puis la liste des filtres des tâches 1 à 4. Expected: tout vert.
- [ ] **Step 3: Commit** — `docs(sessions): individual placements`
