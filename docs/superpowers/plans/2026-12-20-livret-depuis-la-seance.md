# Livret depuis la séance et visa groupé : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans (exécution en ligne, une revue finale). Étapes suivies par cases à cocher.

**Goal:** le formateur remplit le livret de tout le groupe depuis la séance, l'apprenti signe ce qu'il a lu, et le mois se vise en une fois.

**Architecture:** un dossier `Sessions/Booklets/Journal`. `SeanceJournals` écrit (séance, observations), `MonthJournal` est la seule lecture d'un mois (vivant ou figé), `CentrePages` fige à la signature et au visa. `BookletAccess` part des inscriptions **et** des contrats d'alternance.

**Tech Stack:** Laravel 12, PostgreSQL (RLS), Inertia React TS, Pest.

**Spec:** `docs/superpowers/specs/2026-12-20-livret-depuis-la-seance-design.md`

## Global Constraints

- Travail 2 000 caractères, observation 500 ; français partout ; jours de Paris.
- Absent : « Absent », jamais de motif. Le tuteur ne voit jamais la partie centre.
- Aucune cote de groupe ne remplace une cote différente sans réponse explicite.
- Textes personnels dans `$auditPersonal` ; RLS sur toute table ; `IndividualPlanning` seule source des attendus.
- Verrous : séance puis page. Requêtes bornées sur la page Séance et le visa groupé.
- `DESIGN.md` : pas de `font-medium` nouveau, tokens seulement, cibles tactiles de 44 px sur la page Séance.

## Review Focus

- Séance modifiée entre l'affichage et la signature : 409, rien n'est figé.
- Mois signé avant cette version (`journal` nul) : reste sans lignes, jamais « à compléter ».
- Séance déplacée vers un mois visé ou signé ; séance annulée après signature.
- Stagiaire en rattrapage, deux inscriptions dans le même dossier, formation sans la compétence.
- Deux personnes qui enregistrent la même séance : la seconde est prévenue.

---

### Task 1: Livret dès le dossier

**Files:** Modify `Public/Paperwork.php`, `Admissions/.../AlternanceFacts.php`, `AdmissionsServiceProvider.php`, `Booklets/BookletAccess.php`, `FollowUpBookletController.php`, `pages/sessions/booklets/index.tsx`, libellé du droit. Test `Booklets/BookletFromDossierTest.php`.

**Interfaces:** Produces `Paperwork::registerAlternanceParcours(Closure(): QueryBuilder)` / `alternanceParcours(): QueryBuilder` (colonnes `dossier_id`, `person_id`). `BookletAccess::parcours(User)` garde son type et ses colonnes `enrolments.*` (sous-requête nommée `enrolments`, `training_session_id` nul pour un contrat).

- [ ] Tests rouges : contrat sans inscription visible pour `own`, `das` (DAS du dossier) et `all`, pas pour « Ses séances » ; dossier annulé ou à la corbeille : rien ; dossier annulé avec livret ouvert : lisible ; après inscription dans une session d'un autre DAS, le DAS du dossier garde l'accès ; un seul parcours ; liste « Pas encore inscrit », titre de la formation du contrat ; « À traiter » les compte.
- [ ] Code, tests verts, commit.

### Task 2: Cote par compétence (centre)

**Files:** Modify `FollowUpGrid.php`, gabarits PDF, `follow-up-booklet.tsx`. Test `FollowUpGridTest.php`.

**Interfaces:** `FollowUpGrid::competenceKey(string $type, string $competence): string` ; chaque compétence de `tree()` porte `key` et `centre` ; `gridsMany(list<pair>): array<key, {training_id, types}>` et `marksMany(list<pair>): array<key, array<skill_key, level>>` en nombre fixe de requêtes ; `set()` accepte une clé de compétence côté centre seulement.

- [ ] Tests rouges : clé distincte de celle d'un savoir-faire, non orpheline, refusée côté entreprise et stage, imprimée.
- [ ] Code, commit.

### Task 3: Tables et écriture de la séance

**Files:** Create migration `2027_02_28_000004_create_seance_journals.php`, `Journal/SeanceJournal.php`, `Journal/SeanceObservation.php`, `Journal/SeanceJournals.php`. Test `Booklets/Journal/SeanceJournalsTest.php`.

**Interfaces:** `SeanceJournals::saveWork(Seance, ?string $work, list<string> $competences, int $revision, User)`, `saveObservation(Seance, dossier, person, ?string, User)`, `mark(Seance, string $key, ?string $level, ?pair, ?bool $replace, User): list<string>` (noms en conflit), `previous(Seance): ?SeanceJournal`, `toFill(Collection<Seance>): array<seance id, true>`. `follow_up_pages.journal` jsonb, `journal_hash`.

- [ ] Tests rouges : futur et annulé refusés ; révision périmée = 409 ; observation refusée sur un mois visé et sur une ligne signée ; groupe = présents sans cote, conflits nommés puis gardés ou remplacés ; présence exigée pour coter ; séance avec livret non supprimable.
- [ ] Code, commit.

### Task 4: Lecture unique, gel, empreinte

**Files:** Create `Journal/MonthJournal.php`. Modify `CentrePages.php`, `CompanyPages.php`, `CompanyAnswering.php`, `BookletView.php`, PDF, pages React. Test `Journal/MonthJournalTest.php`.

**Interfaces:** `MonthJournal::forMany(list<pair>, ?string $from, ?string $to): array<key, array<'Y-m', Month>>` ; `Month` = `{rows, added, outside, pending, legacy, last, fingerprint}` ; `CentrePages::signTrainee(..., fingerprint)`.

- [ ] Tests rouges : § 6 et § 7 de la conception, un test par puce.
- [ ] Code, commit.

### Task 5: Page Séance

**Files:** Create `Journal/SeanceBookletController.php`, `pages/sessions/seance.tsx`, `components/sessions/seance-booklet.tsx`. Modify routes, `my-planning.tsx`, `session-attendance.tsx`, `PlanningRows`. Test `Journal/SeancePageTest.php`.

- [ ] Tests rouges : accès (formateur, rattrapage, hors périmètre sans saisie, 404), mention « Livret à compléter », requêtes bornées.
- [ ] Code, commit.

### Task 6: RGPD, suppression, documentation

**Files:** `BookletAnonymisation`, `BookletMerge`, `PageImport`, export, dictionnaire, guides, CHANGELOG, `CLAUDE.md` du module. Test `Journal/JournalGdprTest.php`.

### Task 7: Visa groupé et signatures à la suite

**Files:** Create `Journal/GroupVisa.php`, `Journal/GroupVisaController.php`, `pages/sessions/booklets/visa.tsx`, `pages/sessions/booklets/sign.tsx`. Test `Journal/GroupVisaTest.php`.

**Interfaces:** `GroupVisa::rows(User, TrainingSession, string $month)` ; `visa(User, TrainingSession, string $month): array{done: int, failed: list<string>}`.

- [ ] Tests rouges : prêt / à signer / à compléter avec nom du formateur ; un échec n'annule pas les autres ; aucun contenu du voisin dans la page de signature ; requêtes bornées.
- [ ] Code, commit.

### Task 8: Revue finale, parcours à l'écran sur la démo.
