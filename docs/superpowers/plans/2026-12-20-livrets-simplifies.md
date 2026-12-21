# Livrets simplifiés — plan

> Exécution : inline (executing-plans), une revue finale.

**Goal :** la formation montre et règle son livret ; l'écran des livrets montre chaque formation par DAS ; la liste Livrets se filtre par DAS et formation et dit pourquoi un livret manque.

**Spec :** `docs/superpowers/specs/2026-12-20-livrets-simplifies-design.md`.

## Global Constraints

- Catalogue n'importe jamais Sessions ; Sessions passe par `Catalogue\Trainings` (service public).
- Droits : actions de réglage = `admissions.settings` ; liste Livrets = `sessions.booklets.manage` et son périmètre.
- Requêtes bornées : l'écran « Par formation » et la liste lisent en lot (test du nombre de requêtes).
- Interface en français, DESIGN.md (pas de `font-medium`, cibles 44 px, tokens seulement).

## Review Focus

1. Une formation archivée ou désactivée : absente de « Par formation », choix refusé (404).
2. « Changer » vers un livret d'un autre type, archivé, ou d'un autre organisme : refusé.
3. Filtre Formation sur un apprenti sans session (contrat seul) : il apparaît sous la formation de son contrat.
4. Raison d'absence montrée hors périmètre : jamais (le stagiaire n'apparaît que dans le périmètre).
5. Couper « Autres stagiaires » avec des livrets déjà saisis : les pages restent lisibles (règle existante de `BookletAccess`).

## Task 1 : actions de la formation (Sessions)

Files : `Booklets/Templates/TrainingBooklet.php` (service), `TrainingBookletController.php`, `routes/sessions.php`, `Catalogue/Trainings.php` (`setFollowUpBooklet(string $id, bool $on): void`, audité), `TrainingTemplatesBlock.php`.

- `TrainingBooklet::choose(string $trainingId, BookletKind $kind, ?string $templateId)` : `null` retire le choix de la formation ; sinon le livret doit être du type, non archivé, non par défaut (422 sinon).
- `TrainingBooklet::personalise(string $trainingId, BookletKind $kind, User $by): BookletTemplate` : copie du livret qui s'applique (`resolve`), nom « <formation> », affectée à la formation seule.
- Routes sous `livrets/modeles/formations/{trainingId}` : `POST choisir`, `POST personnaliser`, `POST autres-stagiaires` ; 404 pour une formation inconnue ou archivée.
- Bloc : clé `booklet_templates` gardée, titre « Livret », deux cartes (`kind`, `name`, `why` avec le nom du DAS, `preview_href`, `options` des livrets du type, `chosen`, `others_enabled` pour Centre), `can_edit`.
- Tests (`TrainingBookletTest`) : choisir puis revenir ; refus type/archivé/défaut ; personnaliser lie la copie à la seule formation et passe avant le DAS ; interrupteur écrit `follow_up_booklet` ; lecture seule sans le droit ; 404 formation inconnue.

## Task 2 : écran « Livrets des formations »

Files : `BookletTemplateController::index`, `pages/sessions/booklet-templates/index.tsx`, `app-sidebar.tsx` (libellé « Livrets des formations »).

- Prop `by_das` : `[{das, trainings: [{id, title, href, alternance: {name, why}, centre: {name, why, enabled}, trainees, list_href}]}]`, formations actives seulement, `trainees` = inscrits suivis (`Attendances::ATTENDING`) des sessions de la formation, une requête groupée.
- Écran : DAS repliés, un seul ouvert, recherche par nom.
- Tests : contenu et raisons ; nombre de requêtes indépendant du nombre de formations.

## Task 3 : liste Livrets

Files : `FollowUpBookletController::index`, `pages/sessions/booklets/index.tsx`, page session (`sessions/sessions/show.tsx`, prop `booklets_href`).

- Filtres `?das=` (DAS de la session, ou du dossier pour un contrat seul) et `?formation=` (formation de la session, ou du contrat).
- Avec un filtre session ou formation : tous les inscrits suivis de ces sessions figurent ; sans livret, `missing` = « Livret désactivé pour les stagiaires hors alternance de cette formation » (+ `settings_href` avec le droit) ; apprenti d'une formation sans contrat saisi : sans objet (il n'est pas apprenti).
- Bouton « Livrets du groupe » sur la session (droit `sessions.booklets.manage`).
- Tests : filtres, raison, périmètre `das`.

## Task 4 : documentation, revue finale, écran, livret Word (local, hors dépôt).
