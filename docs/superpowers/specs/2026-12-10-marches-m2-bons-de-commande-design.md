# Marchés publics — M2 : bons de commande, consommation, alertes

Date : 2026-12-10. Statut : à valider par l'utilisateur (relu par un constructeur ; questions tranchées le 2026-12-10). Cadrage : `2026-12-10-region-marches-publics-cadrage.md` (§ 6, M2). Socle : `2026-12-10-marches-m1-socle-design.md` (M1, PR 150, publié en 0.15.67).

## 1. Intention

Sur un marché Région à bons de commande, l'acheteur lance chaque action par un **bon de commande (BC)** : une session, avec des places, des heures et un montant commandés. CAP FORMATION doit voir, par BC, par lot et pour le marché, **ce qui est commandé et ce qui est consommé** (places, heures réalisées, montant), et le responsable du marché doit être **prévenu** d'un dépassement ou d'une fin de période proche, sans aller chercher l'information.

## 2. Décisions de l'utilisateur (2026-12-10)

| Question | Réponse |
|---|---|
| À quoi correspond un BC ? | **Une action / session.** |
| Un BC couvre-t-il plusieurs sessions ? | **Une seule session.** |
| Que suivre ? | **Heures réalisées, places et montant.** |
| Qui reçoit les alertes ? | **Le responsable de l'engagement** (« À traiter » de son accueil) ; visibles sur la fiche pour tous ceux qui la voient. |
| Préavis de fin de période | **Réglable par organisme** (30 jours par défaut). |
| Approche | **A — BC lié au lot et à sa session**, consommation calculée à la lecture. |
| Lot : commandé vs consommé | **Les deux, séparés** : « consommé sous BC » comparé au commandé ; « consommé total du lot » comparé aux places et heures du lot. |
| Dépassement après la fin | **Alerte gardée 90 jours après la fin** du marché ; « fin proche » s'arrête à la date de fin. |

## 3. Approches considérées

- **A (retenue)** : table des BC sous un lot, session visée facultative à la saisie (le BC arrive souvent avant la création de la session) ; rattacher un BC à une session la range aussi sous le lot (rattachement M1). Consommation calculée à la lecture, en requêtes groupées.
- B : la session ne se range sous un lot que par un BC. Écartée : une convention ou un marché sans BC n'en a pas ; M1 serait à reprendre.
- C : comme A, avec une photo de la consommation chaque nuit. Écartée pour M2 : chiffres d'un jour de retard ; à reconsidérer si le calcul à la lecture devient lent (mesuré par le test de budget de requêtes).

## 4. Bons de commande

### 4.1 Données (`commitment_orders`, module Marches, `tenant_id`, RLS, `BelongsToTenant`, audit, suppression logique)

- `lot_id` (obligatoire) ; `number` (n° du BC, obligatoire, unique par engagement hors corbeille) ; `ordered_on` (date du BC, obligatoire) ;
- `training_session_id` (facultatif ; **unique hors corbeille** : une session a au plus un BC) ;
- quantités commandées, toutes facultatives et ≥ 0 : `places` (entier), `hours` (décimal 8,2, comme `commitment_lots.hours`), `amount` (décimal 12,2, comme `max_amount`) ;
- période facultative `starts_on` / `ends_on` (`ends_on ≥ starts_on`) ; `notes` (dans `$auditPersonal`).

*Mon choix* : une session n'a qu'un BC. Un avenant modifie les quantités du BC ; l'ancienne valeur reste dans le journal d'audit (pas affichée sur la fiche). Un vrai second BC pour la même session sera traité s'il se présente.

### 4.2 Règles

- Le BC appartient à un lot de l'engagement ; ses champs se saisissent depuis la fiche engagement (section du lot), sous le droit `marches.manage` et son périmètre (comme les lots en M1).
- **Session visée** : choisie parmi les sessions visibles dont la formation est couverte par le lot (même sélecteur et mêmes contrôles que le rattachement de session M1). Si la session n'est pas encore rangée sous un lot, elle est **rattachée au lot du BC** dans la même transaction ; déjà rangée sous ce lot : rien à faire ; si elle l'est à un autre lot : refus « Cette session est rattachée à un autre lot. » ; si elle a déjà un BC : refus « Cette session a déjà un bon de commande. »
- Détacher une session d'un lot (M1) est refusé tant qu'un BC de ce lot la vise : « Un bon de commande vise cette session. » Supprimer un lot qui a des BC est refusé (comme pour les rattachements, M1).
- Supprimer un BC : suppression logique ; le rattachement de la session au lot reste.
- Supprimer un engagement : refusé s'il a des BC (même message que M1, étendu : « … sessions, financements ou bons de commande rattachés »).

## 5. Consommation

Toujours calculée à la lecture, en un nombre fixe de requêtes quel que soit le nombre de BC, de lots ou de stagiaires. Base : les **stagiaires financés par le lot** de M1 (inscriptions couvertes par un financement rattaché au lot, non refusé, dont le financeur est l'acheteur).

| Grandeur | Par BC (sa session) | Par lot | Par engagement |
|---|---|---|---|
| Places | entrées (inscrits + confirmés + abandons) des stagiaires financés de la session | M1 inchangé | M1 inchangé |
| Heures réalisées | Σ `realised_minutes` (`Sessions\Public\RealisedHours::forEnrolments`) des stagiaires financés de la session | Σ sur tous les stagiaires financés du lot | Σ des lots |
| Montant consommé | selon l'unité de prix du lot (`meta.unit`) : `hour` → heures réalisées × prix unitaire ; `place` → places × prix unitaire ; `flat` ou sans unité → non calculé (« — ») | idem sur le lot | Σ des lots calculés |
| Commandé | quantités du BC | Σ des BC du lot (places, heures, montant) | Σ des lots |

- Heures : minutes entières, affichées en heures (« 152 h 30 ») ; montants en `brick/math`, jamais de float, arrondi au centime demi supérieur.
- Une inscription couverte par deux financements du même lot compte une fois (comme les places M1).
- **Lot, deux consommés** (décision utilisateur) : « sous BC » = stagiaires financés des sessions qui ont un BC du lot, comparé au commandé (Σ BC) ; « total » = tous les stagiaires financés du lot (M1), comparé aux places et heures du lot. Une session rangée sous le lot, avec des stagiaires financés mais sans BC, est signalée « Sans bon de commande ».
- *Mon choix* : les heures ne comptent que pour les inscriptions qui comptent une place (inscrits, confirmés, abandons) ; jamais une inscription annulée ou en liste d'attente.
- **Une seule définition de « financé »** : le calcul des places M1 (`PlaceCounts`) et la consommation partagent le même résolveur lot → inscription → (état, session), pour ne pas diverger.
- Un BC dont la session n'a aucun stagiaire financé affiche 0 et rappelle l'alerte M1 « sans financement du marché ».
- Les heures d'un stagiaire comptent toutes ses heures réalisées dans la session (y compris rattrapages, `by_module` avec `module_id` nul), comme la facturation.

## 6. Alertes

Une **alerte** est calculée par engagement (jours de Paris) : le dépassement jusqu'à **90 jours après** la date de fin de l'engagement (décision utilisateur, constante `OVERRUN_GRACE_DAYS`), la fin proche jusqu'à la date de fin :

- **Dépassement** :
  - places : total du lot > places du lot ; sous BC > Σ places des BC du lot ; session > places de son BC ;
  - heures réalisées : mêmes trois comparaisons avec les heures ;
  - montant consommé : session > montant de son BC ; sous BC > Σ montants des BC du lot ; Σ des lots calculés > `max_amount` de l'engagement (un lot « forfait » ne compte pas dans cette somme, *mon choix* : rien à calculer, la fiche l'indique).
  (Une valeur de référence vide ne déclenche rien.)
- **Fin proche** : `ends_on` de l'engagement, ou d'un de ses BC, compris entre aujourd'hui et aujourd'hui + N jours (N = réglage, § 7).
- *Mon choix* : la période d'un BC hors de celle de l'engagement est acceptée avec un avertissement à la saisie (« La période du bon de commande dépasse celle du marché. »), pas refusée.

Affichage :
- **Fiche engagement** : badges par BC et par lot (« Dépassement : 3 places », « Heures dépassées de 12 h », « Fin dans 18 jours »), un encadré en tête qui liste les alertes. Visible par tous ceux qui voient la fiche.
- **Liste des engagements** : pastille d'alerte, filtres « Avec alerte » et « Mes engagements » (responsable) ; le filtre d'alerte s'applique avant la limite de 500 lignes.
- **« À traiter »** : source `marches.alerts` dans un nouveau groupe **« Marchés »** (ajouté à `TodoSources::GROUPS`, Core ne connaît que le nom), droit `marches.view`, comptée **seulement pour le responsable** (`responsible_user_id`) : nombre d'engagements dont il est responsable et qui ont au moins une alerte ; lien vers la liste filtrée sur ses engagements avec alerte. Cache existant de `TodoSources` (60 s, préfixé tenant).
- Aucun e-mail en M2 (l'accueil suffit ; le résumé quotidien « À traiter » existant le reprend s'il couvre déjà toutes les sources).

## 7. Réglage

`tenants.settings.marches.ending_notice_days` : entier de 1 à 365, **30 par défaut** ; lu par une classe `Marches\MarchesSettings` (modèle : `Crm\Settings\CrmFollowUpSettings`, relu à chaque appel). Page de réglage propre à Marches (Marches n'importe pas le Crm) dans l'administration, sous le droit de gestion des réglages existant : « Marchés publics », champ « Prévenir de la fin d'un marché ou d'un bon de commande (jours avant) ».

## 8. Écrans

- **Fiche engagement**, section de chaque lot : tableau « Bons de commande » (n°, date, session, période, commandé / consommé pour places, heures, montant, alertes) ; « Ajouter un bon de commande », modifier, supprimer (droit de gestion) ; ligne de total du lot (commandé Σ BC, consommé, places et heures du lot).
- **Bloc « Marché public » de la session** (M1) : n° du BC et sa consommation (places, heures, montant) quand un BC vise la session.
- **Fiche du financeur** (bloc M1) : inchangé, sinon un indicateur d'alerte sur la ligne de l'engagement.

## 9. Frontières et lectures

- Marches lit les heures par `Sessions\Public\RealisedHours::forEnrolments` (existant, requêtes en nombre fixe) et les inscriptions couvertes par les services publics ajoutés en M1 (`Billing::fundingCoverage`, `SessionLookup`). Aucune table de Sessions nommée.
- Core ne connaît pas Marches : seul le nom du groupe « Marchés » s'ajoute à `TodoSources::GROUPS`.

## 10. Hors M2

Facturation (M4) ; pièce jointe du BC scanné (à ajouter si demandé, `TenantStorage`) ; e-mail d'alerte ; photo de nuit (approche C) ; BC sur plusieurs sessions ; corbeille des engagements et BC.

## 11. Documentation

Dictionnaire de données (`commitment_orders`), `tms/docs/marches.md`, `tms/docs/admin.md` (réglage), guide utilisateur (sections Marchés), `CLAUDE.md` du module, CHANGELOG.

## 12. Laissé au constructeur

Noms des routes et composants, forme exacte des badges (design system), page de réglage précise, découpage du service de consommation (`Marches\Consumption\…`), budget de requêtes de la fiche et de « À traiter » (test `tms-query-budget`).
