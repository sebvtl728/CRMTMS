# Notes d'architecture : Qualite

Chargé par Claude Code quand il travaille dans ce dossier. Règles générales : `CLAUDE.md` à la racine du dépôt.

## Module Qualité (Qualiopi) : points d'architecture à connaître

Code dans `tms/app/Modules/Qualite/` (`Qualiopi`, `Public`). Guide : `tms/docs/qualite.md` ; tables : `tms/docs/data-dictionary.md`. Spec : `docs/superpowers/specs/2026-11-19-qualiopi-design.md`.

- **Référentiel dans le code** (`QualiopiReferential`, version `2026`, décret n° 2026-728 : 7 critères, 33 indicateurs, champ d'application, évolutions) ; texte transcrit d'un document d'information, `VERIFY_NOTICE` affiché (à vérifier sur Légifrance). Une version suivante = nouvelle constante de version, l'historique reste (`referential_version`).
- **Suivi** (`quality_indicators`, ligne créée à la première modification ; sans ligne : applicable, à faire ; non applicable exige une justification) et **preuves** (`quality_proofs` : fichier vérifié par son contenu, 20 Mo, zone `quality` de `TenantStorage` ; lien http(s) ; note) ; droits `qualite.view` / `qualite.manage` sans périmètre (défauts : administrateur, direction).
- **Mesures automatiques** : registre `Qualite\Public\Measures::register($indicateur, $cle, fn () => [label, value, detail?, tone?])` ; chaque module déclare les siennes dans son `boot` (`Catalogue\Quality`, `Sessions\Quality`, `Admissions\Quality`) et lit ses propres tables ; une mesure en erreur affiche « Mesure indisponible ». Le module Qualité n'importe aucun autre module que Core (`ModuleBoundariesArchTest`).
- **Dossier d'audit** : `QualityExport` (ZIP temporaire : `sommaire.pdf` par `PdfRenderer` + `indicateur-NN/<fichier>`, noms nettoyés et dédoublonnés ; journalisé `qualite.qualiopi.exported` ; Gotenberg en panne = 503).
- **Registres** (`Qualite/Registers/`) : `quality_complaints` (31) et `quality_actions` (32), écrits par `Registers` (réclamation close = réponse + date, CHECK ; action réalisée = date + résultat, CHECK), référentiels `complaint_channel` et `improvement_source` (règle locale, Qualité n'importe pas le Crm), mesures `RegisterMeasures` (12 mois de Paris) ; `complainant`, `description`, `response` dans `$auditPersonal`.
- **Écrans** : la fiche vide le cache de préchargement Inertia (`router.flushAll()`) après chaque modification, sinon la liste préchargée par le menu revient périmée.

- **Session d'une réclamation** (`quality_complaints.training_session_id`) : Qualité ne lit pas les sessions ; Sessions déclare recherche, libellés et visibilité par `Public\SessionComplaints::register` et y lit `counts` (null sans `qualite.view`) et `pdf` pour l'archive de session. `Public\Indicators` donne les titres d'indicateurs aux autres modules.
