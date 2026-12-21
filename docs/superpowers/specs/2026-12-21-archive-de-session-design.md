# Archive de session : conception

Date : 21/12/2026. Validée par le client le 21/12/2026 (choix « à la demande »).

## Pourquoi

Une fois la session finie, ses preuves sont réparties entre le planning, les dossiers, les candidatures, les
questionnaires et le registre qualité. Pour préparer un audit ou répondre à un financeur, il faut les retrouver une par
une. L'archive de session dit ce qui existe, ce qui manque, et réunit les pièces dans un seul fichier.

**Elle ne garantit jamais la conformité Qualiopi** : elle rapproche des pièces et des indicateurs, l'auditeur juge.

## Ce que voit l'utilisateur

- Page d'une session, étape « Synthèse », bloc « Archive de la session » : une ligne par famille de pièces (présente,
  incomplète, manquante), avec un lien vers l'endroit où la compléter. Les familles sans objet tiennent sur une ligne.
- Bouton « Préparer l'archive » à partir du dernier jour de la session. Un export incomplet reste possible.
- Case « Joindre les justificatifs d'absence » (décochée) : ils peuvent contenir des données de santé.
- L'archive se prépare en arrière-plan, reste téléchargeable 7 jours par la personne qui l'a demandée, puis est effacée.
  Les pièces d'origine ne bougent pas ; on peut la refaire.

## Contenu du ZIP

`sommaire.pdf` (session, stagiaires, formateurs, heures prévues et réalisées, familles avec leur état, leurs fichiers et
leurs indicateurs) et un dossier par famille :

| Dossier | Pièces | Indicateurs |
|---|---|---|
| `01-programme` | programme de la formation (généré ce jour) | 5, 6 |
| `02-conventions-contrats` | conventions et contrats signés, sinon émis avec la mention « non signé » | 5 |
| `03-convocations` | convocations, contrat individuel et règlement intérieur s'ils existent | 9 |
| `04-positionnement` | tests déposés et copies des tests en ligne | 8 |
| `05-emargement` | feuilles signées des mois, feuilles papier scannées | 12 |
| `06-absences` | justificatifs, seulement sur demande | 12 |
| `07-livrets` | livret de suivi, partie entreprise, ouverture signée | 10, 11 (13 en alternance) |
| `08-stages` | livret de stage | 28 |
| `09-questionnaires` | résultats anonymes à chaud et à froid | 30, 2 |
| `10-attestations` | attestations de fin de formation (et d'entrée) | 11 |
| `11-certificats-realisation` | certificats de réalisation | aucun : justificatif pour le financeur |
| `12-formateurs` | aucune pièce : liste dans le sommaire, CV et diplômes « non gérés dans Octopus » | 21 |
| `13-reclamations` | fiche des réclamations liées à la session | 31 |

Les titres d'indicateurs viennent du référentiel de l'application (`QualiopiReferential`), jamais d'une copie. L'autorisation
de droit à l'image n'est pas une preuve de formation : elle n'est pas jointe.

## Règles

- Une pièce archivée est copiée après vérification de son sha256, jamais refaite. Altérée ou perdue, elle est signalée dans
  le sommaire et n'empêche pas l'export. Programme, livrets du mois, copies de test, résultats et réclamations n'ont pas
  d'archive : ils sont produits au moment de l'export et le sommaire le dit.
- Droit « Exporter l'archive d'une session » (`sessions.archive.export`, périmètre own/das/all) : administrateur, direction,
  assistant, responsable de DAS (ses DAS). Il ne donne accès à rien de plus : chaque famille applique ses propres droits. Une
  famille hors des droits est notée « Non visible avec vos droits », jamais « manquante ».
- L'auditeur n'a pas de compte : on lui remet le ZIP.
- Chaque demande et chaque téléchargement sont au journal d'audit, sans nom ni donnée de santé.
- L'anonymisation d'un stagiaire efface les archives encore stockées de ses sessions.

## Approches étudiées

1. **À la demande (retenue).** Toujours à jour, rien de plus à conserver ni à anonymiser. L'état d'hier n'est pas gardé.
2. Archive figée à la clôture. Preuve d'un état daté, mais copie durable de données personnelles et pièces tardives
   (questionnaire à froid) absentes.
3. Dépôt dans le dossier Qualiopi. Mélange preuves de l'organisme et preuves d'une session. Écartée.

## Technique

- `Sessions\Public\ArchivePieces` : registre ; chaque module déclare ses familles (`ArchiveFamily`), avec des fichiers lus
  seulement à la fabrication (`ArchiveFile`). Sessions ne lit aucune table d'un autre module.
- `Sessions\Archive\*` : demande, travail en file longue, ZIP, sommaire, purge. Table `session_archives` (RLS), zone `exports`.
- Qualité n'importe que Core : elle offre `Qualite\Public\{Indicators,SessionComplaints}` ; Sessions lui déclare la recherche
  de sessions pour le champ facultatif « Session » d'une réclamation (`quality_complaints.training_session_id`).

## Hors périmètre

CV et diplômes des formateurs, dépôt automatique dans un coffre, archive de plusieurs sessions à la fois.
