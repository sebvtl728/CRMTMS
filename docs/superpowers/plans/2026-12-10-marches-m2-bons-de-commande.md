# Marchés M2 — bons de commande, consommation, alertes : plan

> Exécution : en ligne (superpowers:executing-plans), revue de toute la branche à la fin.

**Goal:** bons de commande d'un lot (un par session), consommation (places, heures réalisées, montant) par BC / lot / engagement, alertes (dépassement, fin proche) sur la fiche, la liste et « À traiter » du responsable, réglage du préavis.

**Spec:** `docs/superpowers/specs/2026-12-10-marches-m2-bons-de-commande-design.md` (autorité).

## Global Constraints
- Tenant + RLS + `BelongsToTenant` + audit (`notes` dans `$auditPersonal`), migration numérotée après la dernière (`2027_02_17_000011…`), via `pgsql_owner`.
- Montants décimaux (12,2) comme M1 (`Marches\Money`, `brick/math`), jamais de float ; heures en minutes entières.
- Marches ne nomme aucune table d'un autre module (`ModuleBoundariesArchTest`), lit `Sessions\Public\RealisedHours`, `Billing`, `SessionLookup`.
- Textes en français ; jours de Paris.

## Review Focus
1. Une inscription couverte par deux financements du lot ne compte ses heures qu'une fois.
2. Un BC dont la session n'a aucun financé : consommation 0, pas de faux dépassement.
3. Unité « forfait » ou sans unité : montant « — », absent de Σ vs `max_amount`.
4. Alerte de dépassement 90 jours après la fin, plus ensuite ; fin proche bornée [aujourd'hui, +N].
5. Requêtes bornées pour la fiche et pour « À traiter » quel que soit le nombre de BC.

---

### Task 1 : table et écriture des BC
- Create: migration `2027_02_17_000012_create_commitment_orders_table.php`, `Marches/Orders/CommitmentOrder.php`, `Marches/Orders/OrderWriter.php` (`save(PublicCommitment, array, User): CommitmentOrder`, `delete(CommitmentOrder, User)`).
- Modify: `SessionLinks::attach` (même lot = idempotent), `SessionLinks::detach` (refus si BC), `CommitmentWriter::delete|deleteLot` (BC), provider (morph alias), routes `POST {commitment}/orders`, `DELETE {commitment}/orders/{orderId}`.
- Tests `tests/Feature/Marches/OrdersTest.php` : crée, n° unique par engagement, session rattachée au lot du BC, session d'un autre lot refusée, 2e BC sur la session refusé, détacher une session visée refusé, lot / engagement avec BC non supprimables, quantités négatives refusées, avertissement de période hors marché, 403 hors périmètre de gestion.

### Task 2 : consommation
- Create: `Marches/Places/FundedEnrolments.php` (résolveur partagé lot → inscription → [statut, session]) ; `Marches/Consumption/Consumption.php` (`forCommitment(PublicCommitment): array` : par BC, par lot `under_orders` / `total` / `ordered`, engagement).
- Modify: `PlaceCounts` sur le résolveur.
- Tests `ConsumptionTest.php` : heures d'un stagiaire présent, non comptées pour annulé / liste d'attente, doublon de financement compté une fois, montant heure et place, forfait « — », sous BC vs total, BC sans financés = 0, budget de requêtes.

### Task 3 : alertes, réglage, « À traiter »
- Create: `Marches/Alerts/CommitmentAlerts.php` (`for(Collection<PublicCommitment>): array<id, list<alert>>`), `Marches/MarchesSettings.php`, `Marches/Http/MarchesSettingsController.php`, `Marches/Todo/MarchesTodo.php` ; groupe « Marchés » dans `TodoSources::GROUPS`.
- Tests `AlertsTest.php` : chaque dépassement, borne 90 jours, fin proche [0, N], réglage 1..365 et défaut 30, compte « À traiter » du seul responsable.

### Task 4 : écrans
- Fiche engagement (BC par lot, totaux, alertes), liste (pastille, filtres `alert`, `mine`), bloc session (n° BC et consommation), page de réglage.
- Tests de pages dans `CommitmentPagesTest.php` / `BlocksTest.php` ; lint, types, build.

### Task 5 : documentation
- Dictionnaire, `docs/marches.md`, `docs/admin.md`, guide, `Marches/CLAUDE.md`, CHANGELOG.
