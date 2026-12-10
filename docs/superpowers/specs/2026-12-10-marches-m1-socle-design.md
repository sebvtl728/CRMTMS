# Marchés publics — M1 : socle (engagements, lots, rattachements, places) : conception

Date : 2026-12-10. Statut : **validé par l'utilisateur le 2026-12-10** (règle de comptage des places tranchée le 2026-12-10 : stagiaires **financés** par le marché). Cadrage d'ensemble : `2026-12-10-region-marches-publics-cadrage.md` (approche A et ordre M1 → M6 validés).

## 1. Intention

CAP FORMATION exécute des marchés de la Région (et d'autres acheteurs publics), des conventions / subventions et des aides individuelles. Aujourd'hui Octopus ne connaît que des **financements de dossier** : rien ne dit qu'une session « appartient » au lot 2 du marché régional, combien de places ont été achetées ni combien il en reste. M1 décrit l'engagement une fois et y rattache sessions et financements, pour que chacun voie, depuis la session, le dossier, la fiche du financeur ou l'engagement, à quel marché se rattache l'activité et où en sont les places. **Demandé avant le test réel.**

## 2. Buts, non-buts, anti-buts

**Buts**
- Créer un engagement public : type, acheteur (fiche financeur), n°, intitulé, DAS, période, montant maximum, mode de facturation (pour M4), notes.
- Décrire ses lots : formations couvertes, places achetées, prix unitaire et unité.
- Rattacher une session à un lot ; rattacher un financement de dossier à un lot.
- Voir par lot et pour l'engagement : places achetées, entrées, abandons, restantes — comptées sur les **stagiaires financés par le lot** (§ 6).

**Non-buts (incréments suivants)** : bons de commande et heures consommées (M2), appels d'offres (M3), facturation (M4), prescription (M5), export Région/FSE (M6), pièces jointes de l'engagement (M2, avec les bons de commande).

**Anti-buts** : un type, un mode ou une unité codé en dur (tout est référentiel par organisme) ; une table de financeurs en double (l'acheteur est la fiche financeur du CRM) ; Marches qui lit les tables de Sessions, du CRM ou du Catalogue ; Sessions, Crm, Catalogue, Finance ou Core qui importent Marches ; une saisie en plus pour les gestionnaires quand la session est déjà rattachée (le financement se propose seul).

## 3. Approche (rappel)

Nouveau module `tms/app/Modules/Marches/` (`MarchesServiceProvider` dans `bootstrap/providers.php`, après Finance). Il possède ses tables ; il lit les autres modules par leurs services publics et s'affiche chez eux par leurs registres de blocs (`SessionBlocks`, `DossierBlocks`, `Crm\Public\FicheBlocks`). Écartées : tout dans Finance (rôle débordé), simple type de financement + n° en texte (ni places ni lots).

## 4. Données

Toutes les tables : `tenant_id uuid not null`, `BelongsToTenant`, `Rls::enable`, UUID v7, journalisées (`Auditable`). Skill `tms-new-table` pour chacune. Migrations numérotées après la dernière existante.

### 4.1 `public_commitments` — engagements publics

| Colonne | Type | Rôle |
|---|---|---|
| `type_id` | uuid FK `reference_items` (liste `commitment_type`) | Marché, Accord-cadre, Convention / subvention, Aide individuelle (paramétrable) |
| `buyer_organisation_id` | uuid FK `organisations` | Acheteur : une fiche financeur (`Crm\Public\Funders::find` non nul, sinon 422 « Choisissez un financeur de l'annuaire ») |
| `reference` | string(100), null | N° de marché / de convention ; unique par (`tenant_id`, acheteur, `reference`) hors corbeille quand renseigné |
| `title` | string(200) | Intitulé |
| `das_id` | uuid FK `reference_items` (DAS), null | Périmètre « Ses DAS » ; vide = visible seulement en « Tout » ou par son responsable |
| `starts_on`, `ends_on` | date | Jours de Paris, CHECK `ends_on >= starts_on` |
| `max_amount` | numeric(12,2), null, ≥ 0 | Montant maximum HT (centimes entiers en PHP, `brick/math`) |
| `billing_mode_id` | uuid FK `reference_items` (liste `commitment_billing_mode`), null | Par dossier / Global par lot / Forfait par place / Avance, acomptes, solde. Stocké seulement en M1 ; M4 lira `meta.billing` (`dossier` \| `lot_hours` \| `per_place` \| `schedule`), jamais le code |
| `responsible_user_id` | uuid FK `users`, null | Responsable (périmètre « Les siens », avec `created_by`) |
| `notes` | text, null | `$auditPersonal` |
| `created_by`, `updated_by`, horodatages, `deleted_at` | | Suppression logique |

**État affiché** (jamais stocké) : « À venir » (avant `starts_on`), « En cours », « Terminé » (après `ends_on`), en jours de Paris.

### 4.2 `commitment_lots` — lots

| Colonne | Type | Rôle |
|---|---|---|
| `commitment_id` | uuid FK, cascade | |
| `number` | string(20) | « 1 », « 2a »… ; unique par engagement |
| `title` | string(200) | |
| `places` | int, null, ≥ 0 | Places achetées (vide = sans plafond, ex. aide individuelle) |
| `unit_price` | numeric(12,2), null, ≥ 0 | Prix unitaire HT |
| `pricing_unit_id` | uuid FK `reference_items` (liste `pricing_unit`), null | Heure stagiaire, Place, Forfait (paramétrable ; `meta.unit` = `hour` \| `place` \| `flat` pour M4) |
| `hours` | numeric(8,2), null | Volume d'heures stagiaire acheté (lu en M2) |
| `position` | smallint | Ordre |
| horodatages, `deleted_at` | | Un lot qui a des rattachements ne se supprime pas (409) |

Un engagement a toujours au moins un lot : la création crée « Lot unique » (`number` « 1 ») ; l'utilisateur le renomme ou en ajoute.

### 4.3 `commitment_lot_trainings` — formations d'un lot

(`lot_id`, `training_id` FK `trainings`), unique. Vide = toutes les formations. Le module se déclare dans `Catalogue\TrainingUsage` (une formation d'un lot ne se supprime pas).

### 4.4 `commitment_session_links` — session ↔ lot

(`lot_id` FK, `training_session_id` FK `training_sessions`, `created_by`, horodatages). **Unique sur `training_session_id`** : une session relève d'un seul lot. La formation de la session doit être couverte par le lot (422 sinon). **Ce rattachement ne compte aucune place** : il range la session sous le lot (fiche engagement, bloc session) et sert à **proposer** le lot aux financements de ses stagiaires (§ 7). Une session annulée garde son rattachement. Les FK sont des contraintes de migration (précédent : `funder_profiles.organisation_id`), jamais des lectures dans le code PHP.

### 4.5 `commitment_funding_links` — financement ↔ lot

(`lot_id` FK, `funding_id` FK `fundings`, cascade, `created_by`, horodatages). **Unique sur `funding_id`**. Le financeur du financement doit être l'acheteur de l'engagement (422 sinon) ; un financement **refusé** ne se rattache pas (422) ; un financement refusé après rattachement reste affiché « Refusé » et ne compte plus. **C'est ce rattachement qui compte les places** (§ 6). Une aide individuelle se gère ainsi sans rattacher de session.

### 4.6 Référentiels (par organisme, `ReferenceUsage::register` pour chaque colonne)

- `commitment_type` : Marché, Accord-cadre, Convention / subvention, Aide individuelle.
- `commitment_billing_mode` : Par dossier, Global par lot (heures × prix), Forfait par place, Avance – acomptes – solde (`meta.billing`).
- `pricing_unit` : Heure stagiaire, Place, Forfait (`meta.unit`).

Valeurs créées chez tous les organismes par migration de données (`set_config('app.tenant_id', …)`), comme les types financeurs.

## 5. Ce que Sessions doit exposer

Étendre les services publics existants plutôt que d'en dupliquer la lecture : `Sessions\Public\Billing` lit déjà financements et dossiers (`fundingsOfFunder`, `allows`). `SessionsVisibility` n'est pas public : le service public l'enveloppe. Requêtes groupées, budget testé (`tms-query-budget`). Noms au choix du constructeur :

- **Places d'un ensemble de financements** `fundingPlaces(list $fundingIds)` → par financement : statut, et les inscriptions qu'il couvre avec leur état — l'inscription visée (`enrolment_id`) ; sinon les inscriptions non annulées de la ligne visée (`dossier_line_id`) ; sinon celles du dossier ; sessions à la corbeille exclues ;
- **Financements d'un dossier** `fundings(string $dossierId)` → id, financeur, type, montant, statut, n° de prise en charge, et pour chacun les sessions des inscriptions couvertes (même règle) ;
- **Sessions** `sessions(list $ids)` → libellé (`TrainingSession::label`), n°, formation, DAS, dates, état ;
- **Recherche** `searchSessions(User $viewer, string $q, ?list $trainingIds, int $limit = 20)` → sessions visibles du viewer (enveloppe `SessionsVisibility`) ; et `canViewSession(User, string $id)` pour le contrôle au rattachement.

Sessions n'importe pas Marches ; seuls ces services et les registres existants sont touchés.

## 6. Comptes de places (décision utilisateur : stagiaires financés par le marché)

Une place du lot = une **inscription couverte par un financement rattaché au lot** (règle de couverture au § 5), comptée une seule fois même si deux financements du même lot la couvrent. Ainsi une session mixte Région + OPCO ne compte que les stagiaires Région, et une aide individuelle compte sans rattacher de session.

Par lot : **achetées** = `places` ; **entrées** = inscriptions couvertes en état `held` (`EnrolmentStatus::HOLDING_A_PLACE`) ou `abandoned` ; **dont abandons** ; **restantes** = achetées − entrées (négatif : « Dépassement de N places », couleur d'alerte du design system) ; **en attente** (`waitlisted`) affiché à part, non compté. Financements refusés et inscriptions annulées : non comptés. Engagement = somme des lots (restantes seulement si tous les lots ont des places). *Choix proposé* : un abandon consomme la place (§ 10).

Sur la fiche engagement, une session rattachée dont des stagiaires n'ont **pas** de financement rattaché au lot est signalée « N stagiaires sans financement du marché » (aide à ne rien oublier, sans les compter).

## 7. Écrans

Menu « Marchés publics » (droit `marches.view`). Design system `DESIGN.md`, composants shadcn existants.

- **Liste** : intitulé, acheteur, n°, type, période, état, places entrées / achetées ; filtres acheteur, type, état, DAS ; recherche intitulé / n°.
- **Création / modification** : formulaire de l'engagement ; acheteur choisi dans les financeurs (`Crm\Public\Funders::all`) ; lots modifiables en ligne (n°, intitulé, formations, places, prix, unité, heures).
- **Fiche engagement** : en-tête (acheteur cliquable, n°, période, état, montant max, mode de facturation), tableau des lots avec leurs comptes (§ 6), sessions rattachées par lot (libellé, dates, alerte « sans financement du marché »), financements rattachés (dossier, stagiaires couverts, montant, statut) ; « Rattacher une session » (recherche `search`, formations du lot d'abord).
- **Session** (bloc `SessionBlocks` « Marché public ») : lot rattaché avec lien vers l'engagement et places restantes du lot ; sinon « Rattacher à un marché » : engagements en cours dont un lot couvre la formation ; « Détacher » (aucun effet sur les financements déjà rattachés).
- **Dossier** (bloc `DossierBlocks` « Marché public », position avant la facturation) : chaque financement dont le financeur est l'acheteur d'un engagement montre son lot ou un sélecteur (lots des engagements en cours de cet acheteur). **Proposition automatique** : quand **toutes** les sessions des inscriptions couvertes par le financement sont rattachées à un **même** lot dont l'engagement a ce financeur pour acheteur, ce lot est pré-sélectionné ; sinon (aucune, ou plusieurs lots) rien n'est proposé. Un clic « Rattacher » enregistre (pas d'écriture silencieuse).
- **Fiche entreprise du financeur** (`FicheBlocks`, type organisation) : ses engagements (intitulé, n°, période, places entrées / achetées).

## 8. Droits

`Marches\Permissions` (groupe « Marchés publics »), **avec périmètre** (`Core\Access\Scopes` : `own` = responsable ou créateur, `das`, `all`) :

- `marches.view` — consulter engagements et blocs ; défaut : admin, direction (`all`), responsable DAS (`das`), assistant (`all`).
- `marches.manage` — créer, modifier, supprimer, rattacher / détacher ; défaut : admin, direction (`all`), responsable DAS (`das`).

Rattacher une session exige aussi de pouvoir **consulter** la session (`Sessions\Public` / `SessionsVisibility`) ; rattacher un financement exige de pouvoir consulter le dossier (`Billing::allows`). Les `Route::bind` renvoient 404 hors périmètre. Aucun test sur un nom de rôle.

## 9. Règles transverses

- Frontières : ajouter au `ModuleBoundariesArchTest` « Marches n'atteint les autres modules que par `Sessions\Public`, `Crm\Public`, `Catalogue\(Trainings|TrainingData|TrainingUsage)` et Core » et « Sessions, Crm, Catalogue, Core, Connectors, Finance n'importent pas Marches ».
- RGPD : aucune donnée personnelle propre (les stagiaires restent dans Sessions) ; `notes` dans `$auditPersonal` ; les rattachements d'un financement disparaissent avec lui (cascade).
- Corbeille : une session ou un dossier à la corbeille garde son rattachement (restauration) ; ses inscriptions ne comptent plus (le service ne renvoie pas les sessions à la corbeille).
- Documentation : `tms/docs/marches.md` (guide, chapitre ajouté au test de couverture du guide), `data-dictionary.md`, `admin.md` (référentiels, droits), note `tms/app/Modules/Marches/CLAUDE.md`, CHANGELOG.
- Tests (TDD) : architecture (tenant, RLS, frontières), droits et périmètres, validations (acheteur financeur, formation couverte, financeur = acheteur, unicités), comptes de places (états d'inscription, corbeille, plusieurs lots), proposition du lot sur le dossier, budget de requêtes de la liste et de la fiche.

## 10. Décisions et choix

**Décidé par l'utilisateur (2026-12-10)** : une place = un stagiaire **financé** par le lot (financement rattaché), pas tout stagiaire de la session.

**Choix de conception (à corriger si besoin)** :
1. Une session relève d'un seul lot ; son rattachement range et propose, il ne compte pas.
2. Un abandon consomme la place.
3. Un engagement sans DAS est visible en « Tout » et par son responsable seulement.
4. Pas de proposition de lot quand les sessions couvertes par un financement relèvent de plusieurs lots ou d'aucun.
5. Financement refusé : non rattachable ; refusé après coup : affiché, non compté. Session annulée : rattachement gardé, inscriptions annulées non comptées.

## 11. Laissé au constructeur

Noms exacts des classes, routes et composants React ; forme du sélecteur ; ordre des colonnes ; découpage en commits.
