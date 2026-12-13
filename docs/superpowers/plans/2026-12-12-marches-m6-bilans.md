# Marchés M6a — Bilans d'engagement : plan

> Exécution : superpowers:executing-plans (inline), TDD. Spec : `docs/superpowers/specs/2026-12-12-marches-m6-bilans-design.md` (fait autorité).

**Goal :** trois exports depuis la page d'un engagement (bilan PDF, bilan CSV, liste nominative CSV), chiffres identiques à la page.

**Architecture :** `Marches\Reports\CommitmentReport` et `TraineeRows` assemblent les services existants (`PlaceCounts`, `Consumption`, `LotOrientation`, `FundedEnrolments`, `Sessions\Public\*`) ; `Http\CommitmentReportController` rend CSV (`;`, BOM) et PDF (`PdfRenderer`), journalise. `Sessions\Public\Exits` gagne `entered_on`, `left_on`, `abandon_reason`.

## Global Constraints

- CSV « ; », UTF-8 avec BOM, dates JJ/MM/AAAA, heures « 12,5 », montants « 1 234,56 ».
- Fichiers `bilan-<n° slug>-<AAAA-MM-JJ>.pdf|csv`, `stagiaires-<n° slug>-<AAAA-MM-JJ>.csv`.
- Bilan : `marches.view` (404 hors périmètre par le bind) ; liste nominative : périmètre `marches.manage` (403).
- Journal `marches.report.exported`, sujet = engagement, `['format' => 'pdf'|'csv'|'trainees']`, aucune donnée personnelle.
- Requêtes en nombre fixe quel que soit le nombre de lots / stagiaires.

## Review Focus

1. Engagement sans lot rattaché à aucun stagiaire : exports vides mais valides (en-tête, lignes à zéro).
2. Stagiaire sorti dans le futur (date de sortie > aujourd'hui) : ni « sorti » dans le bilan ni date de sortie dans la liste.
3. Utilisateur `marches.view` « own » hors périmètre : 404 ; lecteur sans gestion : 403 sur la liste nominative.
4. Caractères `;`, guillemets et retour à la ligne dans un intitulé de lot : CSV toujours lisible (échappement de `fputcsv`).
5. Total « — » quand un lot n'a pas de places achetées.

### Task 1 : Exits étendu (Sessions)
- Test `tests/Feature/Sessions/ExitsPublicTest.php` (ou fichier existant) : `Exits::forEnrolments` renvoie `entered_on` (date d'entrée, `null` si absente), `left_on` brut et `abandon_reason` (libellé) d'un abandon.
- Code : même requête, colonnes ajoutées ; libellé du motif par le lot de `ReferenceItem` déjà lu.

### Task 2 : CommitmentReport
- Test `tests/Feature/Marches/CommitmentReportTest.php` : engagement de 2 lots ; par lot `places` (= `PlaceCounts`), `hours` (`ordered`, `realised` en minutes), `amount_cents` consommé, `prescribers`, `exits` (= `LotOrientation`) ; `total` (places achetées « null » si un lot sans places) ; en-tête (`buyer`, `reference`, `title`, `period`, `as_of`) ; requêtes fixes avec 1 puis 3 lots.
- Signature : `CommitmentReport::for(PublicCommitment $c): array{header: array, lots: list<array>, total: array}`.

### Task 3 : TraineeRows
- Test `tests/Feature/Marches/TraineeRowsTest.php` : une ligne par stagiaire financé (attente comprise, `status_label`), nom/prénom, prescripteur ou « Sans prescription », entrée, sortie seulement si passée, abandon (date + motif), heures prévues/réalisées en minutes, situations, `agreed` ; tri lot, session, nom ; requêtes fixes.
- Signature : `TraineeRows::for(PublicCommitment $c): list<array>`.

### Task 4 : Exports HTTP
- Test `tests/Feature/Marches/CommitmentReportExportTest.php` : `GET marches/{c}/bilan.csv` (BOM, `;`, en-têtes français, ligne « Total », nom de fichier), `bilan.pdf` (PdfRenderer simulé, 200 `application/pdf`), `stagiaires.csv` (403 sans gestion, 404 hors périmètre) ; journal écrit sans nom de personne.
- Code : `Http\CommitmentReportController` (`csv`, `pdf`, `trainees`), routes dans le groupe `marches.view`, vue `resources/views/marches/report.blade.php`.

### Task 5 : Page et documentation
- `pages/marches/show.tsx` : menu « Exporter » (liste nominative seulement si `can.manage`). Test de page : prop d'URL d'export présente.
- `docs/marches.md` § 13, `docs/admin.md` § 28, CHANGELOG, `Marches/CLAUDE.md`, `Sessions/CLAUDE.md` (Exits). Front : lint, types, build.
