# Suivi de l'apprenant en agenda — plan d'implémentation (livraison 1)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** remplacer la fenêtre « Planning individuel » par un onglet **Agenda** (mois / semaine, panneau d'actions) sur la page de suivi d'une inscription, prêt pour le test réel de début décembre.

**Architecture :** une lecture serveur `IndividualAgenda` (bâtie sur `IndividualPlanning` / `IndividualPlanningView`, filtrée par période) alimente la page Inertia `sessions/sessions/enrolment-follow-up` existante ; le composant `PlanningBoard` est étendu (états individuels, jours en entreprise) ; les écritures restent `IndividualPlanningWriter`, avec un mode « ignorer les séances verrouillées » pour les dispenses en bloc.

**Tech Stack :** Laravel 12 / PHP 8.4, Inertia + React 19 / TypeScript, Tailwind/shadcn, Pest, Playwright.

**Spec :** `docs/superpowers/specs/2026-11-30-suivi-apprenant-agenda-design.md` (§ 5 livraison 1 seulement ; la livraison 2 — frise, porte unique, onglets Émargement / Livret — fera l'objet d'un plan suivant).

## Global Constraints

- Travailler dans un worktree `.claude/worktrees/suivi-agenda`, branche `claude/suivi-agenda` partie de `origin/main` ; y committer d'abord la spec et ce plan. Ne jamais toucher `tms/VERSION` ni publier (une autre session publie 0.15.33 / 0.15.34). Tests d'un worktree : skill `tms-worktree-tests`.
- `IndividualPlanning` reste la **seule** source de « qui est attendu à quelle séance, à quelle heure » : aucune nouvelle lecture de `enrolment_adjustments` hors `IndividualPlanning`, `IndividualPlanningView` et `IndividualPlanningWriter`.
- Aucune règle de calcul nouvelle : heures prévues, verrous (présence / signature saisie, mois clôturé, séance annulée), droits inchangés.
- Interface en français ; DESIGN.md : un seul bleu d'action (tokens `primary`), cartes `rounded-lg`/`rounded-xl` à bordure fine, **aucune ombre**, aucune couleur en dur hors tokens (le hachuré « entreprise » utilise `muted`).
- Motif d'une dispense / d'un rattrapage = donnée personnelle : envoyé au navigateur **seulement** si l'utilisateur peut modifier l'inscription (`Gate::allows('update', $enrolment)`).
- Présence et émargement : mêmes règles que `TraineeFollowUp::mayReadAttendance` ; un formateur « Ses séances » ne les voit que sur ses propres séances.
- Messages d'erreur utilisateur : `ValidationException` ou `UserFacingHttpException`, en français.
- Requêtes bornées : la lecture d'une période ne charge que les séances de la période (skill `tms-query-budget`).
- Semaine = semaine ISO lundi → dimanche contenant la séance, libellé « semaine <numéro ISO> ».

## Review Focus

1. **Semaine à cheval sur un mois clôturé** (lundi en novembre clôturé, reste en décembre) : « Dispenser la semaine » dispense les séances de décembre et compte celles de novembre comme ignorées, sans erreur — test dans la tâche 2.
2. **Séance ajoutée (rattrapage) dans la semaine dispensée** : jamais dispensée ni retirée par l'action en bloc, comptée « ignorée » — test dans la tâche 2.
3. **Module déjà dispensé dans la semaine** : ses séances sont ignorées (pas l'erreur « déjà dispensé du module » qui ferait tout échouer) — test dans la tâche 2.
4. **Lecteur sans droit de modifier** : aucun motif dans les props, `can_edit` faux, aucun bouton d'action rendu — test dans la tâche 1 (props) et la tâche 4 (rendu, via l'e2e de la tâche 6).
5. **Alternant sorti avant la fin du contrat** (`left_on` < fin de contrat) : aucun jour « entreprise » après sa sortie — test dans la tâche 1.

---

### Task 1 : lecture `IndividualAgenda` et props de la page de suivi

**Files :**
- Create : `tms/app/Modules/Sessions/Planning/IndividualAgenda.php`
- Modify : `tms/app/Modules/Sessions/Enrolments/EnrolmentFollowUpController.php`
- Test : `tms/tests/Feature/Sessions/IndividualAgendaTest.php`

**Interfaces :**
- Consumes : `IndividualPlanningView::of(Enrolment, bool $canEdit): array`, `PlanningPeriod::fromRequest(Request)` / `->toArray()` / `->shading()`, `PlanningRows::rows(Collection $seances, User, bool $planner)`, `TraineeFollowUp::mayReadAttendance(TrainingSession, User)`, `Paperwork::alternance(string $dossierId): ?array` (`starts_on`, `ends_on`), `PublicHolidays::between(string, string)`, `PlacementPeriods` (périodes de la session, dates propres du stagiaire).
- Produces : `IndividualAgenda::of(Enrolment $enrolment, PlanningPeriod $period, User $user): array` avec les clés
  `period` (de `PlanningPeriod::toArray`), les clés de `shading()` (`holidays`, `closures`), `seances` (lignes `PlanningRows::rows` + clé `individual`), `company_days` (`list<string>` dates `Y-m-d`), `placements` (`list<{from:string,to:string,label:string}>`), `hours` (`{planned:string, base:string, base_differs:bool, realised:string, past:int, total:int, unsigned:?int}` — `unsigned` = demi-journées non signées, nul si l'utilisateur ne peut pas lire l'émargement), `can_edit` (bool), `can_attendance` (bool), `modules` (comme `IndividualPlanningView`).
  Clé `individual` d'une séance : `{kind:'normal'|'exempted'|'added', own_hours:bool, start:string, end:string, module_exempted:bool, adjustment_id:?string, reason:?string, attendance:?('present'|'partial'|'absent'|'excused'), locked:?('attendance'|'closed'|'cancelled'), session_label:?string}`.
  Prop Inertia de la page : `agenda` (ce tableau), et la page accepte `?onglet=agenda|suivi` (défaut `agenda`) et `?vue=&date=` (ceux de `PlanningPeriod::fromRequest`).

- [ ] **Step 1 : écrire les tests qui échouent** (`IndividualAgendaTest.php`, mêmes helpers que `IndividualPlanningHttpTest.php` : `plSetUp`, `plSession`, `plModule`, `plSeance`, `atEnrol`)
  - `it('lists only the séances of the period with their individual state')` : 3 séances (02/09, 03/09, 15/10), une dispensée motif « VAE », une avec ses horaires 14:00–17:00 ; période mois de septembre → `seances` a 2 lignes ; la dispensée a `individual.kind = 'exempted'`, `reason = 'VAE'` ; l'autre `own_hours = true`, `start = '14:00'`.
  - `it('hides the reason and every action from a reader who cannot update')` : utilisateur avec `SESSIONS_VIEW` seulement → `can_edit` faux, `individual.reason` nul.
  - `it('shows attendance only to who may read it')` : présence `present` saisie ; gestionnaire `ATTENDANCE_MANAGE` → `attendance = 'present'` ; utilisateur `SESSIONS_VIEW` seul → `attendance` nul, `can_attendance` faux.
  - `it('marks company days for an apprentice only, within his contract and stay')` : `Paperwork::registerAlternance(fn ($id) => ['starts_on' => '2026-09-01', 'ends_on' => '2026-09-30', …])`, séances les 02 et 03/09, sortie `left_on = 2026-09-20` → `company_days` contient `2026-09-04`, ne contient ni `2026-09-02`, ni `2026-09-05` (samedi), ni `2026-09-25` ; sans alternance → `company_days` vide.
  - `it('never counts a day with only exempted séances as a company day')` : jour du 03/09 tout dispensé → `2026-09-03` absent de `company_days`.
  - `it('renders the follow-up page with the agenda')` : `GET /sessions/{s}/stagiaires/{e}/suivi?vue=month&date=2026-09-01` → Inertia `sessions/sessions/enrolment-follow-up` avec `agenda.period.view = 'month'` et `follow_up` toujours présent.
  - `it('reads a period with a bounded number of queries')` : 40 séances dans le mois → nombre de requêtes de `IndividualAgenda::of` sous un plafond fixe (voir `tms-query-budget`), identique à 5 séances.

- [ ] **Step 2 : lancer, vérifier l'échec** — `docker compose exec app php artisan test --filter=IndividualAgendaTest` → FAIL (classe absente).

- [ ] **Step 3 : implémenter `IndividualAgenda::of`** — séances de la période = `IndividualPlanning::seancesOf(collect([$e]), $from, $to)` (attendues, ajoutées comprises) + séances dispensées de sa session dans la période (même règle que `IndividualPlanningView`), passées dans `PlanningRows::rows` puis enrichies de `individual` ; motif seulement si `Gate::allows('update', $enrolment)` ; présence seulement si `mayReadAttendance` (pour un formateur « Ses séances », seulement sur ses séances, comme `TraineeFollowUp`) ; jours en entreprise = jours ouvrés de la période (ni week-end, ni férié, ni fermeture), dans `[max(contrat.starts_on, entered_on), min(contrat.ends_on, left_on)]`, **sans aucune séance** de sa session ni ajoutée (dispensées et annulées comprises : un jour qui n'a que des séances dispensées ou annulées n'est pas « entreprise ») ; `hours` repris de `IndividualPlanningView` et `TraineeFollowUp`. Brancher dans `EnrolmentFollowUpController` (prop `agenda`, `PlanningPeriod::fromRequest`).

- [ ] **Step 4 : lancer, vérifier le succès** — même commande → PASS ; puis `--filter=IndividualPlanning` et `--filter=EnrolmentFollowUpPageTest` → PASS.

- [ ] **Step 5 : commit** — `feat(sessions): read a trainee's individual agenda by period`.

### Task 2 : dispense et annulation en bloc qui ignorent les séances verrouillées

**Files :**
- Modify : `tms/app/Modules/Sessions/Planning/IndividualPlanningWriter.php`, `tms/app/Modules/Sessions/Planning/IndividualPlanningController.php`, `tms/routes/sessions.php`
- Test : `tms/tests/Feature/Sessions/IndividualPlanningBulkTest.php`

**Interfaces :**
- Produces :
  - `IndividualPlanningWriter::exemptSeancesSkipping(Enrolment $enrolment, array $seanceIds, ?string $reason): BulkResult`
  - `IndividualPlanningWriter::removeExemptions(Enrolment $enrolment, array $seanceIds): BulkResult`
  - `final class BulkResult` (`tms/app/Modules/Sessions/Planning/BulkResult.php`) : `public int $done`, `public array $skipped` (`array<string,int>` clés `attendance`, `closed`, `module`, `added`, `cancelled`, `not_his`), `message(string $verb): string`.
  - `POST /enrolments/{enrolment}/planning/exemptions` accepte, au lieu de `seance_ids`, `span: 'day'|'week'` + `date: Y-m-d` : le **serveur** résout les séances de son planning de ce jour ou de la semaine ISO (via `IndividualPlanning::seancesOf($e, $from, $to)` pour la dispense, ses dispenses de séance de la plage pour l'annulation) et applique le mode « ignorer » ; `DELETE /enrolments/{enrolment}/planning/exemptions` (`span` + `date`), nom `enrolments.planning.unexempt`. Réponse : redirection avec `status` = `BulkResult::message`. Ainsi une semaine à cheval sur deux mois est entière même en vue mois.
- `exemptSeances` (tout ou rien) reste inchangé pour les appels existants.

- [ ] **Step 1 : tests qui échouent**
  - `it('exempts a whole week and skips locked séances')` : 5 séances lun.–ven., présence saisie le mardi → `done = 4`, `skipped = ['attendance' => 1]`, message « 4 séances dispensées, 1 ignorée (présence déjà saisie). ».
  - `it('skips the séances of a closed month in a week across two months')` : semaine du 28/09 au 04/10, septembre clôturé → seules les séances d'octobre dispensées, celles de septembre dans `skipped.closed`.
  - `it('never exempts an added séance nor a séance of an exempted module')` : → `skipped.added = 1`, `skipped.module = 2`, aucune exception.
  - `it('removes the exemptions of a week')` : 3 dispenses dont une en mois clôturé → 2 retirées, `skipped.closed = 1`, heures prévues recalculées.
  - `it('keeps all-or-nothing for seance_ids')` : appel existant avec une séance saisie → 302 avec erreur `seance_ids`, aucune dispense écrite.
  - `it('refuses a bulk exemption to who cannot update')` : `SESSIONS_VIEW` seul → 403.

- [ ] **Step 2 : lancer** — `--filter=IndividualPlanningBulkTest` → FAIL.

- [ ] **Step 3 : implémenter** — dans le même cadre `write()` (mêmes verrous, ordre des séances par id) ; chaque séance testée avec les gardes existantes, une garde qui lèverait est **comptée** au lieu de lever ; les séances d'un mois clôturé / annulées sont retirées de la liste avant `write()` (qui vérifie mois ouvert et séance vivante) et comptées. Message : « {n} séance(s) dispensée(s) » / « dispense(s) annulée(s) » (rien à faire : « Aucune séance à dispenser. »), suivi de « , {m} ignorée(s) ({raisons}) » avec raisons « présence déjà saisie », « mois clôturé », « module déjà dispensé », « rattrapage », « séance annulée ».

- [ ] **Step 4 : lancer** → PASS, puis `--filter=IndividualPlanning` → PASS.

- [ ] **Step 5 : commit** — `feat(sessions): exempt or restore a day or a week, skipping locked séances`.

### Task 3 : `PlanningBoard` affiche les états individuels et les jours en entreprise

**Files :**
- Modify : `tms/resources/js/components/sessions/planning-board.tsx`

**Interfaces :**
- Produces : `PlanningSeance.individual?: IndividualState` (type exporté, forme de la tâche 1) ; nouvelles props facultatives de `PlanningBoard` : `companyDays?: string[]`, `placements?: { from: string; to: string; label: string }[]`, `selectedId?: string | null`, `toolbar?: React.ReactNode` (à droite de la navigation). Sans ces props, « Planning des séances » et « Mon planning » sont inchangés.

- [ ] **Step 1 : rendu** — `individual.kind === 'exempted'` : `bg-muted text-muted-foreground line-through` (pas la couleur de session) ; `'added'` : bordure `border-dashed border-primary`, libellé `Rattrapage {session_label}` ; `own_hours` : `start` de `individual` et mention « ses horaires » ; pastille de présence (`present` / `partial` / `absent` / `excused`) avec les variantes de `Badge` déjà utilisées par `training-follow-up.tsx` (`ATTENDANCE_VARIANT`), jamais une couleur en dur ; séance sélectionnée : `ring-2 ring-primary`. Jour de `companyDays` : fond hachuré `muted` et libellé « Entreprise » ; jour dans un `placements` : libellé du stage.
- [ ] **Step 2 : vérifier** — `docker compose run --rm vite sh -c "npm run lint && npm run types"` → OK ; `/sessions/planning` et `/mon-planning` inchangés à l'œil (navigateur, http://localhost:8080 servi par le worktree selon `tms-worktree-tests`).
- [ ] **Step 3 : commit** — `feat(sessions): show individual states and company days on the planning board`.

### Task 4 : onglet Agenda, panneau d'une séance, modules et rattrapage

**Files :**
- Create : `tms/resources/js/components/sessions/individual-agenda.tsx` (onglet complet), `tms/resources/js/components/sessions/seance-panel.tsx` (panneau)
- Modify : `tms/resources/js/pages/sessions/sessions/enrolment-follow-up.tsx`
- Delete (repris ici) : le contenu de `IndividualPlanningDialog` dans `tms/resources/js/components/sessions/individual-planning.tsx` — garder seulement ce qui sert encore (`AddSeances` déplacé ou réutilisé)

**Interfaces :**
- Consumes : prop `agenda` (tâche 1), routes de la tâche 2 et existantes (`/enrolments/{id}/planning/*`), `PlanningBoard` (tâche 3).
- Produces : `IndividualAgenda({ agenda, enrolmentId, name })`.

- [ ] **Step 1 : page** — en-tête chiffré (`agenda.hours` : « 721 h prévues » + « (base 994 h) » si `base_differs`, réalisées, séances passées / total, « {n} émargements non signés » si `unsigned` non nul) ; onglets shadcn `Agenda` / `Présences et émargement` (le `TrainingFollowUp` actuel) piloté par `?onglet=` ; navigation de période par `router.get(url, { vue, date, onglet: 'agenda' }, { only: ['agenda'], preserveScroll: true })`.
- [ ] **Step 2 : panneau** (`SeancePanel`, à droite ≥ `lg`, `Sheet` du bas en dessous) : date, horaires (séance et les siens), durée, module, salle, formateur, rattrapage ; présence si fournie ; actions seulement si `agenda.can_edit` et `individual.locked` nul : « Ses horaires » (formulaire arrivée / départ / pause, route `PUT …/seances/{id}/hours`), « Revenir aux horaires de la séance », « Dispenser de cette séance », « … de toute la journée », « … de toute la semaine {n} » (`POST …/exemptions` avec `span: 'day'|'week'` et la date de la séance ; « Dispenser de cette séance » garde `seance_ids`), « Annuler la dispense » de la séance / du jour / de la semaine (`DELETE …/exemptions`), « Retirer le rattrapage » (`DELETE …/adjustments/{id}`). Séance verrouillée : actions désactivées avec la raison (« Présence déjà saisie », « Mois clôturé », « Séance annulée »). Chaque action demande le motif facultatif dans une petite confirmation ; après succès, le `status` flash s'affiche (toast existant) et `agenda` est rechargé (`only: ['agenda']`).
- [ ] **Step 3 : barre** (`toolbar` de `PlanningBoard`) : « Dispenser d'un module » (`Button variant="outline"`, `Dialog` listant `agenda.modules` avec « Dispenser du module » / « Annuler la dispense », routes existantes) et « + Ajouter un rattrapage » (`Button` principal) : mode rattrapage = recherche de session (`GET …/planning/available`), puis ses séances disponibles superposées dans l'agenda (contour pointillé, case à cocher, badge « Chevauche une de ses séances »), motif, « Ajouter {n} séances » (`POST …/additions`), « Annuler » quitte le mode.
- [ ] **Step 4 : vérifier** — lint + types OK ; à l'œil sur C-2026-0010 (S-2026-0004) : dispenser une semaine, voir les heures prévues baisser et le message « … ignorée(s) » ; annuler ; ajouter un rattrapage ; ouvrir en utilisateur lecture seule : aucun bouton.
- [ ] **Step 5 : commit** — `feat(sessions): individual agenda tab with a séance panel`.

### Task 5 : portes vers l'agenda et documentation

**Files :**
- Modify : `tms/resources/js/components/sessions/enrolment-list.tsx`, `tms/resources/js/components/admissions/training-follow-up.tsx`, `tms/resources/js/components/sessions/individual-planning.tsx` (supprimé s'il ne sert plus), `tms/docs/sessions.md` (§ 3 « Planning individuel »), `tms/CHANGELOG.md` (section « Non publié »)
- Test : `tms/tests/Feature/Sessions/AdmissionFollowUpTest.php` (si les props changent)

- [ ] **Step 1** — liste des inscrits et dossier : le bouton « Planning individuel » devient un lien vers `{follow_up_url}?onglet=agenda` (même droit d'affichage qu'aujourd'hui) ; bloc « Suivi de formation » de la candidature : le bouton ouvre la même page (l'URL vient du serveur : ajouter `follow_up_url` à `TraineeFollowUp::forEnrolment` si absent, test Pest correspondant). Plus aucune importation de `IndividualPlanningDialog`.
- [ ] **Step 2** — `sessions.md` § 3 réécrit autour de l'agenda (états, panneau, jour / semaine et séances ignorées, rattrapage, jours en entreprise, ce que voit un lecteur) ; ligne CHANGELOG sans numéro de version.
- [ ] **Step 3 : vérifier** — `php artisan test --filter=Sessions` vert (hors 5 échecs préexistants connus : Microsoft365Test ×2, OutlookSeancesTest, AssignActivityTest, DailyDigestTest) ; lint, types, build ; pint ; phpstan.
- [ ] **Step 4 : commit** — `feat(sessions): open the individual agenda from enrolments and candidatures`.

### Task 6 : parcours Playwright

**Files :**
- Create : `tms/e2e/individual-agenda.spec.ts`

- [ ] **Step 1 : test** — gestionnaire : ouvrir le suivi d'une inscription de 2 semaines de séances, vue semaine, clic sur une séance, « Dispenser de toute la semaine », confirmer → séances barrées, heures prévues diminuées, message affiché ; « Annuler la dispense de la semaine » → retour ; ajouter un rattrapage d'une autre session → séance en pointillé. Utilisateur lecture seule (`SESSIONS_VIEW`) : la séance s'ouvre, aucun bouton d'action.
- [ ] **Step 2 : lancer** — `npm run e2e -- individual-agenda` (pile dédiée port 8081, voir `tms/docs/install.md`) → PASS.
- [ ] **Step 3 : commit** — `test(e2e): individual agenda week exemption and catch-up`.
