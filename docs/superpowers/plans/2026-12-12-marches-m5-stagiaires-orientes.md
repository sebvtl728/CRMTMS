# Marchés M5 : stagiaires orientés — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** recueillir la prescription (candidature), la sortie datée et les situations de sortie / à 6 mois (inscription), émettre l'attestation d'entrée, et les montrer sur les lots d'un marché avec un rappel à 6 mois.

**Architecture :** les données vivent à leur source (Admissions, Sessions) ; Documents et Marches les lisent par deux services de `Sessions\Public` (`Prescriptions`, registre alimenté par Admissions ; `Exits`). Marches ajoute un calcul par lot (`Orientation\LotOrientation`), une source « À traiter » et une page « Suivis à 6 mois ».

**Tech Stack :** Laravel 12 / PHP 8.4, PostgreSQL 17 (RLS), Inertia + React 19 / TS, Pest.

**Spec :** `docs/superpowers/specs/2026-12-12-marches-m5-stagiaires-orientes-design.md`

## Global Constraints

- Interface et messages en français ; dates JJ/MM/AAAA ; **jours de Paris** pour « aujourd'hui ».
- Liste métier = référentiel par organisme (`reference_items`), id stocké, `ReferenceUsage::register` ; le comportement lit `meta.family`, jamais code ni libellé.
- Aucun module n'importe Admissions ; Marches et Documents ne lisent aucune table de Sessions/Admissions (`ModuleBoundariesArchTest`).
- Migrations numérotées après `2027_02_19_000002_…` → `2027_02_20_00000N_…`, jouées par `pgsql_owner`.
- Requêtes en nombre fixe par page (`tms-query-budget`) ; TDD, test rouge vu avant le code.
- Tests sur le worktree : `/private/tmp/claude-501/s/264134377055/scratchpad/t.sh <chemins>` depuis `tms/` ; pint / phpstan selon `tms-worktree-tests`.

## Review Focus

1. Sortie normale lue comme un abandon (dédit facturé, motif exigé, place libérée) → jamais ; seul `status = abandoned` porte le dédit. Test : Task 1 `a normal exit bears no dedit`.
2. Mois clôturé : une sortie (ou son annulation) qui touche un mois clôturé doit être refusée comme l'abandon (`Closures::assertOpenBetween`). Test : Task 1.
3. Prescription d'un dossier à plusieurs stagiaires : seule l'inscription de la personne de la candidature est « orientée ». Test : Task 3.
4. Stagiaire sorti depuis plus de 18 mois sans situation à 6 mois : plus rappelé (fenêtre 6 → 18 mois). Test : Task 6.
5. Situation de sortie sur une inscription non sortie (ni `left_on`, ni session finie) → refus « La situation de sortie se saisit à la sortie du stagiaire. ». Test : Task 2.

---

### Task 1 : Sortie normale datée (Sessions)

**Files :** Modify `app/Modules/Sessions/Enrolments/Enrolments.php`, `app/Modules/Sessions/Enrolments/EnrolmentController.php`, `routes/sessions.php` (à côté de `{enrolment}/abandon`), `resources/js/components/sessions/enrolment-list.tsx` ; Test `tests/Feature/Sessions/EnrolmentExitTest.php`.

**Interfaces — Produces :** `Enrolments::leave(Enrolment $e, CarbonImmutable $leftOn): Enrolment`, `Enrolments::unleave(Enrolment $e): Enrolment` ; routes `POST sessions/enrolments/{enrolment}/leave` (`left_on`), `DELETE …/leave`, même droit que `abandon`.

- [ ] **Step 1 : tests rouges** — `it records a normal exit` (inscription `confirmed`, `leave(…, 2026-11-20)` → `left_on` = 2026-11-20, `status` reste `confirmed`, `abandon_reason_id` null) ; refus : avant l'entrée effective (`entered_on ?? session.starts_on`) « La date de sortie ne peut pas précéder la date d'entrée. », après aujourd'hui (Paris) « La date de sortie ne peut pas être dans le futur. », après `session.ends_on` « La date de sortie ne peut pas suivre la fin de la session. », état non `HOLDING_A_PLACE` → 409 ; mois clôturé après la date → refus (comme `abandon`) ; `unleave` remet `left_on` à null (refusé si `followup_situation_id` posé — ajouté en Task 2, test ajouté là) ; `a normal exit bears no dedit` : règle d'abandon 50 %, sortie normale → `BillingCalculator` détail `dedit` = 0 et heures réalisées arrêtées à `left_on`.
- [ ] **Step 2 :** lancer, voir échouer (méthode absente).
- [ ] **Step 3 :** implémenter dans `Enrolments` sous `locked()` (mêmes contrôles qu'`abandon`, sans motif ni changement d'état ; `unleave` : `Closures::assertOpenBetween(session, left_on)`) ; contrôleur + routes ; bouton « Sortie » (date) à côté de « Abandon », et « Annuler la sortie » quand `left_on` posé sans abandon.
- [ ] **Step 4 :** tests verts + `tests/Feature/Sessions` et `tests/Feature/Finance/Billing*` verts.
- [ ] **Step 5 :** commit `feat(sessions): record a dated normal exit of a trainee`.

### Task 2 : Situations de sortie (Sessions)

**Files :** Create migration `2027_02_20_000001_add_exit_situations_to_enrolments.php`, `app/Modules/Sessions/Public/Exits.php` ; Modify `app/Modules/Core/References/ReferenceList.php` (`ExitSituation = 'exit_situation'`, libellé « Situations de sortie »), `CapFormationReferenceSeeder.php`, `Enrolment.php`, `Enrolments.php`, contrôleur, `enrolment-list.tsx`, `docs/data-dictionary.md` ; Test `tests/Feature/Sessions/EnrolmentExitSituationTest.php`.

**Interfaces — Produces :**
- colonnes `enrolments.exit_situation_id`, `followup_situation_id` (FK `reference_items`, nullable, indexées, `ReferenceUsage::register`), `followup_on` date nullable ;
- référentiel `exit_situation` semé (migration, chaque organisme + seeder) : Emploi `{family: employment}`, Formation `{training}`, Recherche d'emploi `{seeking}`, Autre `{other}` ;
- `Enrolments::recordSituations(Enrolment $e, array $data): Enrolment` (clés présentes seulement : `exit_situation_id`, `followup_situation_id`, `followup_on`) ; route `PUT sessions/enrolments/{enrolment}/situations` ;
- `Sessions\Public\Exits::forEnrolments(list<string> $ids): array<string, array{exit_on: ?string, exit_situation: ?array{id,label,family}, followup_situation: ?array{id,label,family}, followup_on: ?string}>` — `exit_on` = `left_on`, sinon `session.ends_on` si passée (Paris), sinon null ; 2 requêtes max.

- [ ] **Step 1 : tests rouges** — saisie OK sur une inscription sortie (normale, abandon, ou session finie) ; refus sur inscription non sortie « La situation de sortie se saisit à la sortie du stagiaire. » ; `followup_on` < `exit_on` « La date de prise de nouvelles ne peut pas précéder la sortie. », futur refusé ; `followup_situation_id` sans `followup_on` « Indiquez la date de prise de nouvelles. » ; valeur d'une autre liste refusée ; effacement (null) accepté ; `unleave` refusé quand `followup_situation_id` posé (409 « Une situation à 6 mois est saisie : effacez-la avant d'annuler la sortie. ») ; `Exits::forEnrolments` (3 cas d'`exit_on`) en ≤ 2 requêtes ; valeur utilisée non supprimable du référentiel.
- [ ] **Step 2 :** voir échouer.
- [ ] **Step 3 :** migration (`tms-new-table` : FK, index, pas de RLS nouvelle), enum, seed, modèle (`Auditable` déjà ? sinon audit existant de l'inscription), service ; dans la ligne d'inscription, deux sélecteurs « Situation à la sortie » et « À 6 mois » (+ date) visibles une fois sorti.
- [ ] **Step 4 :** verts + `tests/Arch` + `tests/Feature/Core/References*`.
- [ ] **Step 5 :** commit `feat(sessions): exit and six-month situations of a trainee`.

### Task 3 : Prescription sur la candidature (Admissions) et registre `Sessions\Public\Prescriptions`

**Files :** Create migration `2027_02_20_000002_add_prescription_to_candidatures.php`, `app/Modules/Sessions/Public/Prescriptions.php` ; Modify `Candidature.php` (`$fillable`, `$auditPersonal` += `prescription_number`), `CandidatureWriter.php`, `CandidaturePresenter.php`, `CandidatureAnonymisation` (efface les deux), `AdmissionsServiceProvider::boot()` (fournisseur), `resources/js/pages/admissions/candidatures/show.tsx`, `docs/data-dictionary.md` ; Test `tests/Feature/Admissions/CandidaturePrescriptionTest.php`.

**Interfaces — Produces :**
- `candidatures.prescription_number` varchar(50) nullable, `prescribed_on` date nullable ;
- `Prescriptions::register(\Closure(list<string> $enrolmentIds): array<string, array{prescriber_id: string, prescriber_label: string, number: ?string, prescribed_on: ?string}>)` et `Prescriptions::forEnrolments(list<string> $ids): array` (vide sans fournisseur) ;
- fournisseur Admissions : candidature vivante → `dossier_id` → inscription du dossier dont `person_id` = celui de la candidature ; seulement si `prescriber_organisation_id` posé ; 3 requêtes max (inscriptions par `Sessions\Public` existant ou requête via `Admission`, libellés par `Fiches::organisationLabels`).

- [ ] **Step 1 : tests rouges** — saisie n° + date avec prescripteur ; n° ou date sans prescripteur « Choisissez d'abord le prescripteur. » ; date future refusée ; n° > 50 refusé ; anonymisation efface n° et date ; `forEnrolments` : dossier à 2 stagiaires, seul celui de la candidature est retourné ; candidature à la corbeille → rien ; budget de requêtes fixe pour 1 et 5 dossiers.
- [ ] **Step 2 :** voir échouer.
- [ ] **Step 3 :** implémenter ; champs « N° de prescription » et « Date de prescription » sous le prescripteur ; le bloc de candidature du dossier les affiche en lecture.
- [ ] **Step 4 :** verts + `tests/Arch` + `tests/Feature/Admissions`.
- [ ] **Step 5 :** commit `feat(admissions): prescription number and date on a candidature`.

### Task 4 : Attestation d'entrée (Documents)

**Files :** Modify `app/Modules/Documents/Texts/DocumentType.php`, `Texts/DocumentTexts.php`, `DocumentIssuer.php`, `DocumentPdf.php`, écran des textes et liste des documents par stagiaire (front) ; Test `tests/Feature/Documents/EntryCertificateTest.php`.

**Interfaces — Consumes :** `Prescriptions::forEnrolments`, `Exits::forEnrolments`. **Produces :** `DocumentType::EntryCertificate = 'entry_certificate'`, libellé « Attestation d'entrée en formation » ; `perEnrolment` vrai, `afterTraining` faux, `signable` faux, `showsPartnerLogos` vrai ; variables `{prescripteur}`, `{numero_prescription}`, `{date_prescription}`, `{situation_sortie}`.

- [ ] **Step 1 : tests rouges** — émise quand `entered_on ?? session.starts_on` ≤ aujourd'hui ; avant → 409 « L'attestation d'entrée s'émet une fois le stagiaire entré. » ; doublon vivant → 409 « Une attestation d'entrée est déjà émise pour ce stagiaire : annulez-la avant d'en émettre une nouvelle. » ; PDF contient « est entré(e) en formation » et le bloc « Orienté(e) par … prescription n° … du … » quand prescription, sans ce bloc sinon ; attestation de fin : `{situation_sortie}` rendu (vide si non saisie).
- [ ] **Step 2 :** voir échouer.
- [ ] **Step 3 :** textes par défaut — `attestation` : « {societe} atteste que {stagiaire} est entré(e) en formation « {formation} » le {date_entree}. » ; `prescription` (omis si `{prescripteur}` vide) : « Orienté(e) par {prescripteur}, prescription n° {numero_prescription} du {date_prescription}. ».
- [ ] **Step 4 :** verts + `tests/Feature/Documents` + `tests/Arch`.
- [ ] **Step 5 :** commit `feat(documents): entry certificate with the prescription`.

### Task 5 : Orientés et sorties par lot (Marches)

**Files :** Create `app/Modules/Marches/Orientation/LotOrientation.php`, `resources/js/components/marches/lot-orientation.tsx` ; Modify `Http/CommitmentController.php` (`show` : clé `orientation` par lot), `resources/js/pages/marches/show.tsx`, `tests/Arch/ModuleBoundariesArchTest.php` seulement si `MARCHES_FOREIGN_REFERENCE` doit autoriser `Sessions\Public\Prescriptions|Exits` ; Test `tests/Feature/Marches/LotOrientationTest.php`.

**Interfaces — Consumes :** `FundedEnrolments::forLots`, `Prescriptions::forEnrolments`, `Exits::forEnrolments`. **Produces :** `LotOrientation::forLots(list<string> $lotIds): array<string, array{prescribers: list<array{id: ?string, label: string, oriented: int, entered: int, exited: int}>, exits: array{at_exit: array<string,int>, at_six_months: array<string,int>}}>` (clés de famille + `none` ; « Sans prescription » = `id` null, en dernier ; tri par libellé).

- [ ] **Step 1 : tests rouges** — lot avec 3 financés (2 France Travail dont 1 sorti avec situation Emploi, 1 sans prescription) → lignes et compteurs attendus ; `waitlisted` exclu ; budget fixe pour 1 et 4 lots.
- [ ] **Step 2 :** voir échouer.
- [ ] **Step 3 :** implémenter ; tableau « Prescripteurs » et résumé « Sorties » dans la carte du lot (design system).
- [ ] **Step 4 :** verts + `tests/Feature/Marches` + `tests/Arch`.
- [ ] **Step 5 :** commit `feat(marches): oriented trainees and exits per lot`.

### Task 6 : « À traiter » et page « Suivis à 6 mois » (Marches)

**Files :** Create `app/Modules/Marches/Orientation/Followups.php`, `Http/FollowupController.php`, `resources/js/pages/marches/followups.tsx` ; Modify `Todo/MarchesTodo.php`, `routes/marches.php` ; Test `tests/Feature/Marches/FollowupsTest.php`.

**Interfaces — Produces :** `Followups::pending(User $u): list<array{enrolment_id, person_label, commitment_id, commitment_label, lot_label, exit_on, url}>` (engagements dont `$u` est responsable, financés, `exit_on + 6 mois ≤ aujourd'hui < exit_on + 18 mois`, `followup_situation` null) ; source `marches.followups` (« Suivis à 6 mois de stagiaires de marché à renseigner », droit `Permissions::VIEW`, lien `/marches/suivis`) ; route `GET marches/suivis` (`marches.view`).

- [ ] **Step 1 : tests rouges** — sorti il y a 7 mois sans suivi → compté ; 5 mois → non ; 19 mois → non ; suivi saisi → non ; engagement d'un autre responsable → non ; page liste la ligne avec lien vers le dossier ; budget fixe.
- [ ] **Step 2 :** voir échouer.
- [ ] **Step 3 :** implémenter (personnes par `Crm\Public` existant).
- [ ] **Step 4 :** verts.
- [ ] **Step 5 :** commit `feat(marches): six-month follow-ups to record`.

### Task 7 : Documentation

**Files :** `tms/docs/marches.md`, `tms/docs/sessions.md`, guide Admissions (candidature), `tms/docs/admin.md` (référentiel « Situations de sortie »), `tms/CHANGELOG.md` (`[Non publié]`), notes `app/Modules/{Marches,Sessions,Admissions,Documents}/CLAUDE.md` (une ligne chacun).

- [ ] **Step 1 :** rédiger ; **Step 2 :** pint, phpstan, front (`lint`, `types`, `build`) ; **Step 3 :** commit `docs: Marches M5 oriented trainees`.
