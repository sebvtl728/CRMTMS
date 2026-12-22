# Stages en plus pour un seul stagiaire : conception

Date : 2026-12-22. Statut : à valider.

## Intention

Dans le planning d'une session, une période de stage vaut pour tout le groupe. Un stagiaire peut avoir besoin d'autres stages en plus de cette période : d'autres dates, et parfois une autre entreprise avec un autre tuteur. Aujourd'hui, pour lui en ajouter un, il faut créer une période qui s'applique à toute la session.

But : depuis la fenêtre « Stage de [stagiaire] » (bouton **Modifier**), ajouter à ce seul stagiaire autant de stages que nécessaire, chacun avec ses dates, son entreprise et son tuteur, sans toucher aux autres.

## Objectifs

- Un bouton **Ajouter une autre période de stage** dans la fenêtre « Stage de [stagiaire] ».
- Chaque stage en plus a un intitulé, des dates, une entreprise (facultative, choisie ou créée sur place comme aujourd'hui) et un tuteur (même règle).
- Il se modifie et se supprime dans les mêmes conditions qu'une période commune : on ne le supprime plus une fois son livret commencé, et on ne change plus son entreprise ni son tuteur une fois que le tuteur a signé.
- Le planning, le calendrier, les alertes, le planning individuel, le livret de stage, l'archive et la fin de session en tiennent compte, pour ce stagiaire seulement.

## Hors périmètre

- Changer le fonctionnement des périodes communes.
- Plusieurs entreprises dans une même période (option 2, écartée).
- Des stages en plus pour un apprenti en alternance : le livret de stage ne le concerne pas (`BookletProfile`).

## À éviter absolument

- Annuler ou sauter des séances du groupe à cause du stage d'un seul stagiaire.
- Montrer le stage d'un stagiaire dans le devis ou dans les documents de groupe.

## Approches étudiées

1. **Une période propre au stagiaire (retenue par l'utilisateur).** Une `placement_period` qui porte en plus l'inscription de son stagiaire. Le livret (pages, grille, liens tuteur, archive, RGPD), déjà organisé « une page par période et par personne », marche sans changement. Il faut seulement que les écrans de groupe ignorent ces périodes, ou les traitent comme des dates propres au stagiaire.
2. **Plusieurs stages dans une même période** (plusieurs lignes `placement_period_hosts` par stagiaire). Écartée : tout le livret est indexé par `placement_period_id`, il faudrait le réindexer par stage.

## Conception

### Données

- Migration après la dernière (`2027_02_28_000060_…`) : `placement_periods.enrolment_id` uuid **nullable**, clé étrangère vers `enrolments` (suppression en cascade), avec un index. `null` = période commune (comme aujourd'hui) ; renseigné = **stage individuel** de cette inscription. La table a déjà son `tenant_id` et sa RLS.
- Un stage individuel a au plus une ligne `placement_period_hosts`, celle de son stagiaire. Elle porte l'entreprise et le tuteur ; ses `starts_on` / `ends_on` restent vides, puisque les dates du stage sont celles de la période.
- `data-dictionary.md` : nouvelle colonne.

### Écriture (`Planning\PlacementPeriods`)

- `saveIndividual(TrainingSession, Enrolment, array $data, ?PlacementPeriod)` : mêmes règles de dates et d'intitulé que `save`, plus entreprise et tuteur (mêmes contrôles que `setHost`), le tout en une transaction. L'inscription doit appartenir à la session et ne pas être annulée ni en liste d'attente (sinon 422). Appelle `SessionEnd::settle`.
- `delete` : inchangé (livret commencé = 409), valable aussi pour un stage individuel.
- `setHost`, `exemptOwnDates`, `cancelSeancesDuring` sont refusés sur un stage individuel (409) : le stage se modifie par `saveIndividual`, et sa dispense par `exemptIndividual`.
- `exemptIndividual(PlacementPeriod)` : dispense le stagiaire des séances du groupe pendant son stage (`IndividualPlanningWriter::exemptRange`), comme « dispenser » pour des dates propres aujourd'hui.
- Routes : `sessions.placements.individual.store` (`POST /sessions/{trainingSession}/inscriptions/{enrolment}/stages`), `update` et `destroy` sur `{placementPeriod}`, `exempt-seances`. Droit et contrôles identiques aux routes de stage actuelles.

### Lecture : deux familles de lecteurs

- **Lecteurs de groupe**, qui ne prennent que `enrolment_id is null` :
  - `SeanceGenerator` : jours sautés à la génération ;
  - `seancesDuring` / `cancelSeancesDuring` ;
  - `QuotePlanning` : planning joint au devis ;
  - `SeanceRows::options()['placement_days']`.
- **Lecteurs par stagiaire**, qui prennent les périodes communes plus les stages individuels de **son** inscription :
  - `PlacementPeriods::datesFor` : un stage individuel garde ses propres dates ;
  - `IndividualAgenda`, `TraineePlanning`, `Public\Admission`, `PlacementPages` (une page de livret par stage) ;
  - `BookletPieces` (archive), `PlacementAutomation`, `SessionChecklist`, `BookletAccess`, `SessionsTodo`.
  
  Chaque lecteur qui parcourt les périodes d'une session pour un stagiaire saute les stages individuels des autres inscriptions.
- **Alertes** (`ConflictContext::placementsOf`) : un stage individuel donne l'alerte « Stage de {nom} le {jour} (« {intitulé} ») : absence prévue à cette séance. », comme des dates propres. Il ne donne jamais l'alerte de groupe.
- **Fin de session** (`SessionEnd`) : inchangé. Le maximum de `ends_on` compte aussi les stages individuels, donc un stage qui dépasse la fin la fait reculer.
- **Récapitulatif** (`PlanningRecap`) : lit `rows()`. Les stages individuels y apparaissent sous leur stagiaire.

### `rows()` et écran (`session-planning.tsx`)

- `rows()` garde les périodes communes comme aujourd'hui. Chaque ligne de stagiaire reçoit `extra` : la liste de ses stages individuels (id, intitulé, dates, entreprise, tuteur, `seances_during` = séances du groupe où il est encore attendu pendant ce stage).
- Si la session n'a aucune période commune mais des stages individuels, la section « Stages » liste ces stagiaires.
- Fenêtre « Stage de [stagiaire] » : sous l'entreprise, le tuteur et les dates de la période commune, une liste « Autres stages » (intitulé, dates, entreprise, tuteur, Modifier, Supprimer), puis le bouton **Ajouter une autre période de stage**. Ce bouton ouvre le même formulaire : intitulé, dates, entreprise (recherche et création sur place), tuteur (même chose).
- Calendrier du planning : un stage individuel s'affiche comme les dates propres d'un stagiaire aujourd'hui, jamais comme un jour de stage du groupe.
- Le stage d'un stagiaire sans période commune s'ajoute aussi depuis sa ligne, dans la liste des inscrits de l'onglet Planning (même fenêtre).
- DESIGN.md : tokens et composants existants, cibles `min-h-11`, pas de `font-medium`.

### Tests (Pest, d'abord)

- Création, modification et suppression d'un stage individuel : dates hors session refusées, entreprise ou tuteur inconnus refusés, inscription d'une autre session refusée.
- La génération de séances ne saute pas les jours d'un stage individuel.
- `seancesDuring` l'ignore.
- `exemptIndividual` dispense le seul stagiaire concerné.
- L'alerte ne vise que le stagiaire.
- Le devis ne le montre pas.
- Le planning individuel et le livret le montrent pour ce stagiaire, pas pour un autre.
- Un livret commencé empêche la suppression ; un tuteur qui a signé empêche de changer l'entreprise ou le tuteur.
- La fin de session recule si le stage la dépasse.
- Budget de requêtes de `rows()` inchangé (`tms-query-budget`).

### Documentation

- `tms/docs/sessions.md` (stages), `CHANGELOG.md` sous « Non publié », note dans `Sessions/CLAUDE.md` sur la règle « groupe : `enrolment_id is null` ».

## Laissé au développeur

- La forme exacte des props `extra` et des composants React.
- La factorisation du filtre « périodes communes plus stages de cette inscription » en une portée du modèle (`PlacementPeriod::common()`, `PlacementPeriod::for(Enrolment)`).
