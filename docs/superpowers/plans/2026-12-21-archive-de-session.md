# Archive de session Implementation Plan

**Goal:** contrôler les pièces d'une session et les télécharger dans un ZIP avec sommaire.

**Architecture:** un registre public de Sessions reçoit les familles de pièces de chaque module ; un travail en file longue
les assemble pour le demandeur, avec ses droits.

**Tech Stack:** Laravel 12, PostgreSQL (RLS), Gotenberg, ZipArchive, Inertia/React.

**Spec:** `docs/superpowers/specs/2026-12-21-archive-de-session-design.md`

## Global Constraints

- Migrations à partir de `2027_02_28_000050`. Aucune table d'un autre module. Textes en français.
- Jamais « garantit la conformité ». Aucun nom ni donnée de santé dans le journal.

## Review Focus

- Pièce archivée altérée : signalée, l'export continue.
- Deux stagiaires homonymes : deux fichiers distincts.
- Droit retiré entre la demande et le téléchargement : 404.
- Session sans stagiaire, ou annulée : pas de famille faussement manquante, pas d'archive pour l'annulée.
- Page de session : nombre de requêtes indépendant du nombre de stagiaires.

## Tasks

### Task 1: registre et familles
- [ ] `Sessions\Public\{ArchiveFamily,ArchiveFile,ArchivePieces}`, `Qualite\Public\Indicators` ; tests `SessionArchiveCheckTest`.
- [ ] Familles : Sessions (programme, émargement, absences, livrets, stages, formateurs, réclamations), Documents
  (conventions, convocations, attestations, certificats), Admissions (positionnement), Questionnaires.
### Task 2: fabrication
- [ ] Migration `session_archives`, modèle, droit, `SessionArchives::request`, `BuildSessionArchive`, `SessionArchiveBuilder`,
  vue `documents.session-archive`, purge quotidienne, anonymisation ; tests `SessionArchiveExportTest`.
### Task 3: écran
- [ ] Route JSON `sessions/{id}/archive`, composant `session-archive.tsx` sur la Synthèse.
### Task 4: réclamation liée à une session
- [ ] Colonne, `Qualite\Public\SessionComplaints`, champ de recherche ; tests `ComplaintSessionTest`.
### Task 5: documentation, vérification, archive réelle, commit
