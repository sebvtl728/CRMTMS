# Marchés : forfait par session, bons multi-sessions, indemnité d'annulation (MOAIJ) — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** facturer dans le module Marchés un lot « Session (forfait) » (une session réalisée = 16 000 € quel que soit le nombre de stagiaires ; une session annulée par le commanditaire = 10 % du prix), commandé par des bons couvrant plusieurs sessions et facturés à un destinataire choisi par bon, sans double facturation par les dossiers des stagiaires.

**Architecture :** une nouvelle unité de prix (`pricing_unit` `meta.unit = 'session'`) et un drapeau `meta.billable_cancellation` sur `cancel_reason` (référentiels, jamais de constante). Un service unique `Marches\SessionLots\SessionDues` lit, pour les lots « session », l'état de chaque session rattachée (due / indemnité / prévue / annulée) par `Sessions\Public\SessionLookup` et `RealisedHours` ; `BillableQuantities`, `Consumption`, `PlaceCounts`, `CommitmentAlerts`, `CommitmentReport` et le bloc de session le consomment. Les bons d'un lot « session » portent leurs sessions dans `commitment_order_sessions` ; tout bon porte un « Facturé à » (`bill_to_organisation_id`) et `CommitmentBilling` groupe les lignes par (lot, destinataire). Finance retire du dû tout dossier dont les sessions sont facturées par un marché (`Finance\Public\InvoicedElsewhere` étendu aux sessions).

**Tech Stack :** Laravel 12 / PHP 8.4, PostgreSQL 17 (RLS), `brick/math`, Inertia + React 19 / TS + shadcn, Pest.

**Spec :** `docs/superpowers/specs/2026-12-15-marches-forfait-session-design.md` (fait autorité ; § 5 bis = décisions contraignantes). Notes du module : `tms/app/Modules/Marches/CLAUDE.md`, `tms/app/Modules/Finance/CLAUDE.md`.

**Tests :** toutes les commandes `php artisan test …` ci-dessous se lancent **par la skill `tms-worktree-tests`** (pile Docker, worktree monté à la place de `tms/`). Uniquement les tests ciblés de la tâche, jamais la suite complète, jamais deux suites en parallèle. pint et phpstan par la même skill avant chaque commit ; `npm run lint && npm run types` pour les tâches React.

## Global Constraints

- Interface, messages d'erreur et libellés en **français** ; montants affichés `16 000,00 €` (`Marches\Money::display`) ; taux affichés à la française sans zéros inutiles (`10 %`, `12,5 %`).
- Aucune constante « MOAIJ », « CARSAT », « CPAM » ni « 10 % » dans le code : le comportement lit `meta.unit === 'session'` et `meta.billable_cancellation === true`, jamais un code ni un libellé.
- Montants en **centimes entiers** (`brick/math`, jamais de float) ; prix de l'indemnité = `round(prix_cents × taux / 100)` **au plus proche** (`RoundingMode::HalfUp`) : 1 600 000 × 10 % = **160 000** ; 1 599 999 × 12,5 % = **200 000**.
- Clés de rapprochement : forfait `lot:<lotId>:session:<sessionId>:session`, indemnité `lot:<lotId>:session:<sessionId>:cancellation` ; dû = calculé (0 ou 1) − réglé (`CommitmentInvoices::settled`).
- **Session due** dès la première minute réalisée (`RealisedHours::cumulativeUntil(…, false)`) d'une inscription `enrolled|confirmed|abandoned` ; **si la session est annulée**, les minutes de toutes ses inscriptions comptent quel que soit leur état (§ 5 bis 6). **Indemnité** seulement pour une session annulée avec **zéro minute réalisée**, un motif coché et un taux > 0 du lot. Jamais forfait et indemnité pour la même session.
- Lot « session » : refusé en mode de facturation `meta.billing = 'dossier'` (dans les deux sens) ; en mode `schedule`, acomptes et solde à l'acheteur seul ; un financement de stagiaire rattaché au lot est **ignoré** par la facturation, la consommation et les places du lot.
- Bons multi-sessions réservés aux lots « session » ; les autres bons restent « un bon = une session » (`commitment_orders.training_session_id`, inchangé, pas de recopie).
- Frontières (`tests/Arch/ModuleBoundariesArchTest.php`) : Marches lit Sessions seulement par `Sessions\Public\*`, Finance seulement par `Finance\Public\*` ; Finance et Sessions n'importent jamais Marches ; `commitment_order_sessions` ajoutée à `MARCHES_TABLES`.
- Migrations numérotées **après la dernière existante** (`ls tms/database/migrations | tail -1` ; aujourd'hui `2027_02_22_000005_…`, donc `2027_02_23_000001` à `000003` — revérifier au moment d'écrire), jouées par `php artisan migrate --database=pgsql_owner` ; skill **`tms-new-table`** pour la nouvelle table et les nouvelles colonnes.
- Requêtes en nombre fixe quel que soit le nombre de lots, bons, sessions et stagiaires (skill **`tms-query-budget`**) pour `SessionDues`, `BillableQuantities`, `Consumption`, `CommitmentBilling::preview` et la fiche engagement.
- Audit : création/modification de bon (sessions, « Facturé à », sessions commandées) journalisées par `Auditable`, sans donnée personnelle.
- UI : `DESIGN.md`, composants existants de `resources/js/components/marches/` ; aucune couleur en dur.

## Review Focus

1. **Session commencée puis annulée** (une minute réalisée, puis `SessionWriter::cancel` qui passe les inscriptions à `cancelled`) : le forfait reste dû, aucune indemnité. Test dans la tâche 4 (`keeps the flat price of a started session cancelled afterwards`).
2. **Avoir total sur une facture de forfait** : la session redevient due (dû = 1 − 0) et le prix du lot se libère. Tests dans les tâches 4 (`proposes a session again after a total credit note`) et 7 (`frees the lot price after a total credit note`).
3. **Dossier mixte** (une inscription dans une session d'un lot « session », une autre dans une session hors marché) : le dossier n'est **pas** retiré de la facturation (« toutes les inscriptions »). Test dans la tâche 5 (`keeps billing a dossier with a session outside the session lot`).
4. **Session sans bon** ou bon sans « Facturé à » : facturée à l'acheteur, référence Chorus = n° du marché (ou du bon unique). Test dans la tâche 7 (`bills a session without order to the buyer`).
5. **Même session visée par deux bons** (un bon M2 par `training_session_id` et un bon multi-sessions) : refusé. Test dans la tâche 6 (`refuses a session already targeted by another order`).

---

### Task 1: Référentiels — unité « Session (forfait) » et motif d'annulation facturable

**Files:**
- Modify: `tms/app/Modules/Core/References/CapFormationReferenceSeeder.php` (`VALUES['pricing_unit']` + `'Session (forfait)'`, `PRICING_UNITS` + `'session'` ; `VALUES['cancel_reason']` + `'Annulée par le commanditaire'`, nouvelle constante `BILLABLE_CANCELLATION = ['annulee-par-le-commanditaire']` → `meta = ['billable_cancellation' => true]`)
- Modify: `tms/app/Modules/Core/References/ReferenceList.php` (`hasBillableCancellation(): bool` = `$this === self::CancelReason`)
- Modify: `tms/app/Modules/Core/References/ReferenceController.php` (`'has_billable_cancellation'` dans `index`, règle `'meta.billable_cancellation' => ['nullable', 'boolean']` + message « Cochez ou décochez la case. », branche `metaFrom` calquée sur `force_majeure`)
- Modify: `tms/app/Modules/Core/References/ReferenceItem.php` (phpdoc `meta` : `billable_cancellation?: bool`, `unit?: string`)
- Modify: `tms/resources/js/pages/admin/references/index.tsx` (case « Annulation imputable au commanditaire : facturer l'indemnité » quand `has_billable_cancellation`, comme la case force majeure)
- Create: `tms/database/migrations/2027_02_23_000001_seed_session_pricing_and_billable_cancel_reason.php` (modèle : `2027_02_21_000001_seed_region_references.php`, `eachTenant`)
- Test: `tms/tests/Feature/Core/ReferencesTest.php`, `tms/tests/Feature/Marches/SessionPricingReferencesTest.php` (nouveau)

**Interfaces:**
- Produces: item `pricing_unit` code `session-forfait`, `meta.unit = 'session'` ; item `cancel_reason` code `annulee-par-le-commanditaire`, `meta.billable_cancellation = true` ; `ReferenceList::hasBillableCancellation()`.

- [ ] **Step 1: Write the failing tests**

```php
// SessionPricingReferencesTest.php (mkSetUp)
it('seeds the session pricing unit and a billable cancel reason', function () {
    expect(crmItem(ReferenceList::PricingUnit, 'Session (forfait)')->meta)->toBe(['unit' => 'session'])
        ->and(crmItem(ReferenceList::CancelReason, 'Annulée par le commanditaire')->meta)->toBe(['billable_cancellation' => true]);
});
it('adds them to an existing organisme once, and nothing when a reason is already ticked', function () {
    // supprimer (forceDelete) les deux items, cocher « Demande du client », rejouer la migration deux fois (require du fichier, ->up())
    // => pricing_unit session-forfait recréé une seule fois ; aucun « Annulée par le commanditaire » ajouté
});
// ReferencesTest.php
it('ticks and unticks the billable cancellation flag of a cancel reason only', function () {
    // PUT de l'item cancel_reason avec meta.billable_cancellation=true → meta contient true ; false → clé retirée ;
    // même requête sur un abandon_reason → meta inchangée (drapeau ignoré)
});
```

- [ ] **Step 2: Run them to verify they fail** — `php artisan test --filter='SessionPricingReferencesTest|billable cancellation'` → FAIL (item introuvable).
- [ ] **Step 3: Implement** seeder, `ReferenceList`, `ReferenceController`, `ReferenceItem`, la page React et la migration. Migration idempotente par organisme : insère `session-forfait` si aucun item `pricing_unit` de ce code (corbeille comprise) ; insère `annulee-par-le-commanditaire` (position = max + 1, `meta = {"billable_cancellation": true}`) seulement si **aucun** item `cancel_reason` n'a `meta->>'billable_cancellation' = 'true'` et que le code n'existe pas. `down()` retire ces deux codes.
- [ ] **Step 4: Run tests** — même filtre, puis `php artisan migrate --database=pgsql_owner` sur la base de dev → PASS.
- [ ] **Step 5: Commit** — `feat: session flat pricing unit and billable cancel reason references`

### Task 2: Colonnes du lot et mode « Par dossier » refusé

**Files:**
- Create: `tms/database/migrations/2027_02_23_000002_add_session_pricing_to_commitment_lots.php` (`sessions integer null` check ≥ 0 ; `cancellation_rate decimal(5,2) null` check `between 0 and 100`)
- Modify: `tms/app/Modules/Marches/Commitments/CommitmentLot.php` (fillable, casts `sessions` integer, phpdoc ; `unit(): ?string` lisant `meta.unit` de `pricing_unit_id` ; `cancellationRate(): ?BigDecimal`)
- Modify: `tms/app/Modules/Marches/Commitments/CommitmentWriter.php` (`validateLot`, `update`)
- Test: `tms/tests/Feature/Marches/CommitmentWriterTest.php`

**Interfaces:**
- Produces: `CommitmentLot::$sessions` (?int), `CommitmentLot::$cancellation_rate` (?string « 10.00 »), `CommitmentLot::unit(): ?string`, constantes `CommitmentWriter::SESSION_PER_DOSSIER = 'Un lot au forfait par session ne se facture pas par dossier : choisissez un autre mode de facturation.'`.

- [ ] **Step 1: Write the failing tests**

```php
it('saves the planned sessions and the cancellation rate of a session lot', function () {
    // saveLot unit 'Session (forfait)', unit_price '16 000,00', sessions 22, cancellation_rate '10'
    expect($lot->sessions)->toBe(22)->and($lot->cancellation_rate)->toBe('10.00')->and($lot->unitPriceCents())->toBe(1600000);
});
it('ignores the cancellation rate of a lot priced otherwise', function () { /* unit Heure stagiaire, rate 10 → null */ });
it('refuses a rate outside 0 to 100', function () { /* '100,5' → erreur cancellation_rate « Taux invalide (0 à 100). » */ });
it('refuses a session lot on a commitment billed per dossier, both ways', function () {
    // engagement « Par dossier » + saveLot unit session → erreur pricing_unit_id SESSION_PER_DOSSIER
    // engagement « Global par lot » avec un lot session + update billing_mode « Par dossier » → erreur billing_mode_id SESSION_PER_DOSSIER
});
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/Marches/CommitmentWriterTest.php` → FAIL.
- [ ] **Step 3: Implement** : `sessions` (`nullable|integer|min:0|max:10000`), `cancellation_rate` (normalisé par `Money::normalise`, `nullable|numeric|min:0|max:100`, mis à `null` si l'unité choisie n'est pas `session`) ; les deux contrôles de mode dans `validator->after` / `update` (mode lu par `meta.billing` de l'item choisi).
- [ ] **Step 4: Run tests** → PASS.
- [ ] **Step 5: Commit** — `feat: planned sessions and cancellation rate on commitment lots`

### Task 3: `SessionLookup` expose l'annulation et les inscriptions des sessions

**Files:**
- Modify: `tms/app/Modules/Sessions/Public/SessionLookup.php`
- Test: `tms/tests/Feature/Sessions/PublicForMarchesTest.php`

**Interfaces:**
- Produces: `SessionRow` gagne `cancel_reason_id: ?string`, `cancelled_on: ?string` (jour Y-m-d) ; `SessionLookup::enrolmentsOfSessions(list<string> $sessionIds): array<string, list<array{id: string, status: string}>>` (tous états, sessions hors corbeille, une requête).

- [ ] **Step 1: Write the failing tests** — `gives the cancel reason and day of a cancelled session` (après `SessionWriter::cancel($s, $reasonId)` le 2027-03-15 : `cancel_reason_id` = id, `cancelled_on` = `'2027-03-15'`) ; `lists every enrolment of sessions whatever its state` (une `cancelled` et une `enrolled` → deux lignes avec leur `status`).
- [ ] **Step 2: Run** `php artisan test tests/Feature/Sessions/PublicForMarchesTest.php` → FAIL.
- [ ] **Step 3: Implement** dans `rows()` et la nouvelle méthode (jointure `training_sessions.deleted_at is null`, tri `enrolments.id`).
- [ ] **Step 4: Run tests** → PASS.
- [ ] **Step 5: Commit** — `feat: session lookup gives cancellation and enrolments of sessions`

### Task 4: Quantités dues d'un lot « session » (forfait et indemnité)

**Files:**
- Create: `tms/app/Modules/Marches/SessionLots/SessionDues.php`
- Modify: `tms/app/Modules/Marches/Billing/BillableQuantities.php`
- Test: `tms/tests/Feature/Marches/SessionDuesTest.php` (nouveau), `tms/tests/Feature/Marches/BillableQuantitiesTest.php`, helper `msSessionLot()` dans `tms/tests/Feature/Marches/Support/billing.php`

**Interfaces:**
- Consumes: `CommitmentLot::unit()`, `cancellation_rate` (tâche 2) ; `SessionLookup::many` / `enrolmentsOfSessions` (tâche 3) ; `RealisedHours::cumulativeUntil`.
- Produces:
  - `SessionDues::forLots(list<string> $lotIds, ?string $untilMonth = null): array<string, array<string, SessionDue>>` — seulement les lots d'unité `session` ; `SessionDue = array{session_id: string, label: string, state: 'due'|'cancellation'|'planned'|'cancelled', held: int, minutes: int, cancelled_on: ?string}` ; `held` = inscriptions `FundedEnrolments::ENTERED` (0 pour une session annulée).
  - `SessionDues::indemnityCents(CommitmentLot $lot): ?int` (null sans prix ou taux nul/absent).
  - `SessionDues::rateLabel(string $rate): string` (« 10 % », « 12,5 % »).
  - Lignes `BillableQuantities` (phpstan `Row`) : `unit` gagne `'session'|'cancellation'`, nouvelle clé `unit_price_cents: ?int` (null = prix du lot ; l'indemnité y porte son prix), `trainees` = inscriptions à minutes de la session (liste vide pour l'indemnité).
  - Helper de test `msSessionLot(string $mode = 'Global par lot', string $rate = '10'): array{0: PublicCommitment, 1: CommitmentLot}` (lot 16 000,00 € « Session (forfait) », 22 sessions, société posée).

- [ ] **Step 1: Write the failing tests**

```php
it('makes a linked session due from its first realised minute, whatever the number of trainees', function () {
    // msSessionLot ; session rattachée (SessionLinks::attach) avec 3 inscrits non financés ; une présence de Léa
    $row = bqRow(BillableQuantities::forCommitment($c, null), $lot, $session, 'session');
    expect($row['due_quantity'])->toBe(1)->and($row['unit'])->toBe('session')->and($row['unit_price_cents'])->toBeNull();
});
it('owes nothing for a linked session not started', fn () => /* aucune ligne */);
it('proposes a session again after a total credit note', fn () => /* bqSettle(key,1) puis bqSettle(key,-1) → due 1 */);
it('owes the cancellation indemnity of a session cancelled by the buyer with no minute', function () {
    // cancel avec « Annulée par le commanditaire »
    $row = bqRow(…, 'cancellation');
    expect($row['due_quantity'])->toBe(1)->and($row['unit_price_cents'])->toBe(160000);
});
it('owes no indemnity for a reason not ticked, nor without rate', fn () => /* « Effectif insuffisant » → aucune ligne ; taux null → aucune ligne */);
it('keeps the flat price of a started session cancelled afterwards', function () {
    // une présence, puis cancel avec le motif coché → ligne :session due 1, aucune ligne :cancellation
});
it('rounds the indemnity to the nearest cent', fn () => /* prix 15 999,99, taux 12,5 → indemnityCents 200000 */);
it('ignores a trainee funding linked to a session lot', fn () => /* bqFunded sur le lot session → aucune ligne :places/:hours */);
it('reads the session dues in a fixed number of queries', function () {
    // tms-query-budget : 1 lot / 2 sessions puis 3 lots / 6 sessions → même nombre de requêtes de SessionDues::forLots
});
```

- [ ] **Step 2: Run** `php artisan test --filter='SessionDuesTest|BillableQuantitiesTest'` → FAIL.
- [ ] **Step 3: Implement `SessionDues`** : lots + unités (une requête), liens `commitment_session_links` des lots, `SessionLookup::many`, `enrolmentsOfSessions`, `cumulativeUntil(ids, $untilMonth ?? mois de Paris courant, false)`, motifs cochés (`ReferenceItem::withTrashed()` des `cancel_reason_id`, `meta.billable_cancellation`). Règle d'état, dans cet ordre : minutes > 0 (états `ENTERED`, ou tous états si `status = cancelled`) → `due` ; annulée + motif coché + `indemnityCents !== null && > 0` → `cancellation` ; annulée → `cancelled` ; sinon `planned`.
- [ ] **Step 4: Implement dans `BillableQuantities`** : écarter les lots `session` de la boucle des financements (`$agreed`) ; pour chaque lot `session` avec prix, une ligne par session `due` (clé `:session`) ou `cancellation` (clé `:cancellation`, `unit_price_cents = indemnityCents`), ou dès qu'un règlement existe sur la clé (dû = calculé − réglé, comme les places). Lot sans prix : avertissement existant.
- [ ] **Step 5: Run tests** → PASS ; relancer `BillableQuantitiesTest` complet (non-régression heures/places/forfait).
- [ ] **Step 6: Commit** — `feat: due flat price and cancellation indemnity of session lots`

### Task 5: Dossiers « facturés par le marché » et aucun financement proposé

**Files:**
- Modify: `tms/app/Modules/Finance/Public/InvoicedElsewhere.php` (registre des sessions)
- Modify: `tms/app/Modules/Finance/Billing/Dossiers.php`, `tms/app/Modules/Finance/Invoices/Due.php`, `tms/app/Modules/Finance/Plans/BillingBlock.php` (+ composant React du bloc Facturation : bandeau « Facturé par le marché : … »)
- Create: `tms/app/Modules/Marches/Billing/MarketSessions.php` ; Modify: `tms/app/Modules/Marches/MarchesServiceProvider.php`
- Modify: `tms/app/Modules/Marches/Links/SessionFunding.php` (`plan`), `tms/app/Modules/Marches/Links/LotFundingProposal.php` (`propose`)
- Test: `tms/tests/Feature/Finance/InvoicedElsewhereTest.php`, `tms/tests/Feature/Marches/MarketSessionsTest.php` (nouveau), `tms/tests/Feature/Marches/SessionFundingTest.php`

**Interfaces:**
- Produces:
  - `InvoicedElsewhere::registerSessions(string $name, Closure $resolver)` où `Closure(list<string> $sessionIds): array<string, string>` (session id => mention) ; `InvoicedElsewhere::sessionsOf(list<string> $sessionIds): array<string, string>` ; `flush()` vide aussi ce registre.
  - `Dossiers::many` pose `market_billed: ?string` **sur le dossier** (mention de sa première session) quand il a au moins une inscription et que **toutes** ses inscriptions (tous états) sont dans des sessions de `sessionsOf` ; alors chaque financement reçoit aussi `market_billed` = cette mention et `external_billing = true`.
  - `Due::compute` : dossier avec `market_billed` → `['rows' => [], 'soon' => []]` (jamais de facture ni d'avoir proposé) ; props `BillingBlock` : `market_dossier: ?string`.
  - `MarketSessions::invoicedElsewhere(list<string> $sessionIds): array<string, string>` → « Facturé par le marché n° <référence ou titre> – lot <n°> », pour les sessions rattachées à un lot non supprimé d'unité `session` d'un engagement non supprimé (deux requêtes).
  - `SessionFunding::plan` : lot `session` → `targets = []`, `trainees = 0`, `amount_cents = 0`, `needs_amount = false`, `out_of_reach = 0` ; `LotFundingProposal::propose` → `null`.

- [ ] **Step 1: Write the failing tests**

```php
// InvoicedElsewhereTest.php (registre factice)
it('takes a whole dossier out of the due when all its sessions are market billed', function () {
    InvoicedElsewhere::registerSessions('test', fn (array $ids) => array_fill_keys($ids, 'Facturé par le marché n° 2026-12 – lot 1'));
    expect(fiDue($x['dossier']->id))->toBe([]);
    expect(BillingBlock::for($x['dossier']->id, fiManager())['props']['market_dossier'])->toBe('Facturé par le marché n° 2026-12 – lot 1');
});
it('keeps billing a dossier with a session outside the session lot', fn () => /* résolveur ne rend qu'une des deux sessions → dû inchangé */);
it('refuses to validate a dossier draft that became market billed', fn () => /* 409 comme pour un financement */);
// MarketSessionsTest.php
it('declares the sessions of a session lot invoiced elsewhere, not those of an hour lot', …);
// SessionFundingTest.php
it('proposes no funding for a session lot', fn () => /* plan()['trainees'] === 0, propose() === null */);
```

- [ ] **Step 2: Run** `php artisan test --filter='InvoicedElsewhereTest|MarketSessionsTest|SessionFundingTest'` → FAIL.
- [ ] **Step 3: Implement** les interfaces ci-dessus ; `MarchesServiceProvider::boot` : `InvoicedElsewhere::registerSessions('marches', fn (array $ids) => MarketSessions::invoicedElsewhere($ids))`. Finance n'importe pas Marches (`ModuleBoundariesArchTest`).
- [ ] **Step 4: Run tests** + `php artisan test tests/Arch` → PASS.
- [ ] **Step 5: Commit** — `feat: dossiers of session lots are invoiced by the market`

### Task 6: Bons de commande multi-sessions et « Facturé à »

**Files:**
- Create: `tms/database/migrations/2027_02_23_000003_create_commitment_order_sessions_table.php` (table `commitment_order_sessions` : `id`, `tenant_id`, `order_id` FK `commitment_orders` cascade, `training_session_id` FK `training_sessions` cascade, `created_by`, horodatages ; **index unique** `training_session_id` ; `Rls::enable` ; plus `commitment_orders.sessions integer null` check ≥ 0 et `commitment_orders.bill_to_organisation_id uuid null` FK `organisations`)
- Create: `tms/app/Modules/Marches/Orders/CommitmentOrderSession.php` (`BelongsToTenant`, `HasUuids`, `Auditable`)
- Create: `tms/app/Modules/Marches/Orders/OrderSessions.php`
- Modify: `tms/app/Modules/Marches/Orders/CommitmentOrder.php`, `tms/app/Modules/Marches/Orders/OrderWriter.php`, `tms/app/Modules/Marches/Billing/BillingLocks.php`, `tms/app/Modules/Marches/Links/SessionLinks.php` (`detach`), `tms/app/Modules/Marches/Http/OrderController.php`
- Modify: `tms/tests/Arch/ModuleBoundariesArchTest.php` (`commitment_order_sessions` dans les trois alternances de `MARCHES_TABLES`)
- Test: `tms/tests/Feature/Marches/OrdersTest.php`

**Interfaces:**
- Consumes: `CommitmentLot::unit()` (tâche 2) ; `SessionLinks::attach`.
- Produces:
  - `OrderSessions::forOrders(Collection<int, CommitmentOrder> $orders): array<string, list<string>>` (order id => sessions : `commitment_order_sessions` ∪ `training_session_id`, une requête) ; `OrderSessions::orderOfSessions(list<string> $sessionIds): array<string, CommitmentOrder>` (session id => bon vivant).
  - `OrderWriter::save` accepte pour un lot `session` : `session_ids: list<uuid>` (liste complète ; `session_id` ignoré), `sessions: ?int` (0 à 10 000) ; pour tout lot : `bill_to_organisation_id: ?uuid` (validé par `Crm\Public\Funders::find`, sinon « Choisissez un financeur de l'annuaire. » ; égal à l'acheteur → stocké `null`).
  - Messages : `OrderWriter::SESSION_TAKEN = 'Cette session a déjà un bon de commande.'` (réutilisé), `OrderWriter::SESSION_INVOICED = 'Cette session est déjà facturée : faites d\'abord un avoir.'`, `OrderWriter::BILL_TO_LOCKED = 'Une session de ce bon est facturée : son destinataire ne change plus (faites d\'abord un avoir).'`.
  - `BillingLocks::sessionsInvoiced(string $commitmentId, string $lotId, list<string> $sessionIds): bool` (une clé `lot:<lot>:session:<id>:` réglée > 0, lu par `CommitmentInvoices::settled`).
  - Route : `POST marches/{commitment}/orders` inchangée (payload étendu).

- [ ] **Step 1: Write the failing tests**

```php
it('orders several sessions of a session lot and files each under the lot', function () {
    // msSessionLot ; save(['lot_id', 'number' => 'BC-S1', 'sessions' => 11, 'session_ids' => [$a, $b]])
    expect(OrderSessions::forOrders(collect([$order]))[$order->id])->toEqualCanonicalizing([$a, $b])
        ->and(app(SessionLinks::class)->lotsOf([$a, $b]))->toHaveKeys([$a, $b]);
});
it('adds a session later and removes a free one', …);
it('refuses a session already targeted by another order', fn () => /* $a dans BC-S1 puis BC-S2 avec $a → SESSION_TAKEN ; idem session visée par un bon M2 */);
it('refuses to remove an invoiced session or delete its order', fn () => /* bqSettle(lot:…:session:$a:session, 1) → SESSION_INVOICED */);
it('keeps one session per order on other lots', fn () => /* lot heure : session_ids ignoré, training_session_id inchangé */);
it('stores the bill-to organisation and freezes it once a session is invoiced', fn () => /* CPAM ; bqSettle ; changement → BILL_TO_LOCKED */);
it('refuses to detach from the lot a session of a multi-session order', fn () => /* SessionLinks::detach → 409 « Un bon de commande vise cette session. » */);
```

- [ ] **Step 2: Run** `php artisan test tests/Feature/Marches/OrdersTest.php` → FAIL.
- [ ] **Step 3: Implement** migration (skill `tms-new-table`), modèle, `OrderSessions`, `OrderWriter` (sous le verrou existant de l'engagement : ajouts par `fileSession` ; retraits refusés si une clé `lot:<lot>:session:<id>:` est réglée > 0 ; `delete` refusé de même puis suppression des lignes de la table), `SessionLinks::detach` (refus aussi si la session est dans `commitment_order_sessions`), `CommitmentOrder` (fillable `sessions`, `bill_to_organisation_id`), arch test.
- [ ] **Step 4: Run tests** + `php artisan test tests/Arch` + `migrate --database=pgsql_owner` → PASS.
- [ ] **Step 5: Commit** — `feat: multi-session purchase orders and bill-to organisation`

### Task 7: Facturation groupée par destinataire, référence Chorus et verrous

**Files:**
- Modify: `tms/app/Modules/Marches/Billing/CommitmentBilling.php` (`quantities`, `draft`, `consumed`)
- Modify: `tms/app/Modules/Marches/Billing/BillingLocks.php`
- Modify: `tms/app/Modules/Marches/Commitments/CommitmentWriter.php` (`saveLot` appelle le verrou)
- Test: `tms/tests/Feature/Marches/CommitmentBillingTest.php`, `tms/tests/Feature/Marches/BillingGuardsTest.php`

**Interfaces:**
- Consumes: lignes `session`/`cancellation` et `unit_price_cents` (tâche 4) ; `OrderSessions::orderOfSessions` (tâche 6).
- Produces:
  - Chaque facture de `preview` gagne `recipient_id: string` et `recipient_label: string` ; `draft` passe `recipient_id` de la facture (plus l'acheteur en dur).
  - Groupement de la famille non horaire **et** horaire par (lot, destinataire) : destinataire = `bill_to_organisation_id` du bon de la session, sinon l'acheteur ; un lot forfait (`flat`, sans session) va à l'acheteur. `draft_key` inchangé pour l'acheteur, suffixé `:to:<organisationId>` sinon.
  - `buyer_reference` = n° du bon quand toutes les lignes de la facture relèvent d'un même bon (`orderOfSessions`), sinon la référence du marché.
  - Libellés de ligne : forfait `Lot <n> – <session>` unité `session` ; indemnité `Indemnité d'annulation (<rateLabel>) – <session>` unité `forfait`, `unit_price_cents` de la ligne.
  - `consumed()` (mode `schedule`) : `session` → quantité × prix du lot, `cancellation` → quantité × `unit_price_cents`.
  - `BillingLocks::PRICING_LOCKED = 'Des sessions de ce lot sont facturées : son prix, son unité et son indemnité ne changent plus (faites d\'abord un avoir).'` ; `BillingLocks::lotPricingLocked(CommitmentLot $lot): bool` (clé `lot:<id>:…:session|:cancellation` réglée > 0) ; réutilise `BillingLocks::sessionsInvoiced` (tâche 6).

- [ ] **Step 1: Write the failing tests**

```php
it('bills the due sessions of a lot at 16 000 € each, one invoice per recipient', function () {
    // msSessionLot ; bon BC-S1 (sessions A, B) Facturé à CPAM 54 ; session C sans bon ; A, B, C réalisées
    $p = app(CommitmentBilling::class)->preview($c, ['kind' => 'places']);
    expect($p['invoices'])->toHaveCount(2);
    $cpam = collect($p['invoices'])->firstWhere('recipient_id', $cpam54);
    expect($cpam['total_ht_cents'])->toBe(3200000)->and($cpam['buyer_reference'])->toBe('BC-S1');
});
it('bills a session without order to the buyer', fn () => /* C → acheteur, total 1600000, buyer_reference = référence du marché */);
it('adds the indemnity line of a cancelled session', function () {
    // D annulée « Annulée par le commanditaire » → ligne label "Indemnité d'annulation (10 %) – …", unit_price_cents 160000, total 160000
});
it('counts flat prices and indemnities in the schedule balance', fn () => /* mode « Avance – acomptes – solde », 2 dues + 1 indemnité → solde 3360000, à l'acheteur */);
it('freezes price, unit and rate once a session line is validated', fn () => /* cbValidate du brouillon ; saveLot prix 15 000 → PRICING_LOCKED ; taux 20 → idem */);
it('frees the lot price after a total credit note', …);
it('refuses validation when the session was invoiced since', fn () => /* deux brouillons, valider le 2e → 409 MarchesDueCheck::SETTLED */);
it('previews the billing in a fixed number of queries', fn () => /* tms-query-budget : 2 bons/4 sessions vs 4 bons/12 sessions */);
```

- [ ] **Step 2: Run** `php artisan test --filter='CommitmentBillingTest|BillingGuardsTest'` → FAIL.
- [ ] **Step 3: Implement** les interfaces ; destinataire vérifié par Finance (`CommitmentInvoices::draft` refuse déjà une organisation inconnue).
- [ ] **Step 4: Run tests** (+ `BillingReviewFixesTest`, `CommitmentBillingPagesTest` en non-régression) → PASS.
- [ ] **Step 5: Commit** — `feat: bill session lots per recipient with order reference and locks`

### Task 8: Consommation, places, alertes et bilan d'un lot « session »

**Files:**
- Modify: `tms/app/Modules/Marches/Consumption/Consumption.php`, `tms/app/Modules/Marches/Consumption/Labels.php`
- Modify: `tms/app/Modules/Marches/Places/PlaceCounts.php` (`forLots`, `inSessions`, `unfundedInSessions`)
- Modify: `tms/app/Modules/Marches/Alerts/CommitmentAlerts.php`
- Modify: `tms/app/Modules/Marches/Reports/CommitmentReport.php`, `tms/app/Modules/Marches/Http/CommitmentReportController.php` (colonnes CSV), vue PDF du bilan (`tms/resources/views/…/bilan` utilisée par le contrôleur)
- Test: `ConsumptionTest.php`, `PlaceCountsTest.php`, `AlertsTest.php`, `CommitmentReportTest.php`, `CommitmentReportExportTest.php` (dossier `tms/tests/Feature/Marches/`)

**Interfaces:**
- Consumes: `SessionDues::forLots` (tâche 4), `OrderSessions::forOrders` (tâche 6).
- Produces:
  - `SessionCounts = array{ordered: ?int, linked: int, due: int, cancelled_billed: int, amount_cents: ?int}` ; `Consumption` : chaque lot `session` gagne `sessions: SessionCounts` (`ordered` = `lot.sessions`), chaque bon d'un lot `session` gagne `sessions: SessionCounts` (`ordered` = `order.sessions`) ; `total.places` = inscrits `ENTERED` des sessions rattachées, `total.amount_cents` = dues × prix + indemnités ; les autres lots sans clé `sessions` (inchangés). `Labels::sessions(SessionCounts): string` → « 3 sessions réalisées sur 11 commandées · 1 annulée facturée · 49 600,00 € ».
  - `PlaceCounts::forLots` d'un lot `session` : entrées = inscriptions `ENTERED` des sessions rattachées (non annulées) ; `unfundedInSessions` / `inSessions` : rien pour un lot `session` (pas d'alerte « sans financement »).
  - Alertes `overrun` : « BC-S1 : 1 session de plus que commandé » (rattachées > `order.sessions`), « Lot 1 : 1 session de plus que le lot » (rattachées > `lot.sessions`).
  - `CommitmentReport::for` : ligne de lot `sessions: ?SessionCounts` ; CSV/PDF colonnes « Sessions réalisées », « Sessions annulées facturées », « Montant » (vides hors lot `session`).

- [ ] **Step 1: Write the failing tests** — `counts a session lot in sessions and amounts` (2 dues + 1 indemnité, bon de 11 → lot `sessions` = `['ordered' => 22, 'linked' => 3, 'due' => 2, 'cancelled_billed' => 1, 'amount_cents' => 3360000]`) ; `counts the trainees of linked sessions as places without funding` ; `alerts when linked sessions exceed the ordered ones` (12 sessions sur un bon de 11) ; `reports sessions realised and cancelled billed` (CSV : colonnes et `33 600,00`) ; budget de requêtes de `Consumption::forCommitments` inchangé quand le nombre de sessions double.
- [ ] **Step 2: Run** `php artisan test --filter='ConsumptionTest|PlaceCountsTest|AlertsTest|CommitmentReport'` → FAIL.
- [ ] **Step 3: Implement** (une seule lecture `SessionDues::forLots` par appel, réutilisée).
- [ ] **Step 4: Run tests** → PASS.
- [ ] **Step 5: Commit** — `feat: consumption, alerts and report of session lots`

### Task 9: Écrans — fiche engagement, bons, facturation, bloc de session

**Files:**
- Modify: `tms/app/Modules/Marches/Http/CommitmentController.php` (`show` : lot `sessions`, `cancellation_rate`, `consumption.sessions_label` ; bons `sessions`, `session_ids`, `sessions_list [{id,label}]`, `bill_to_organisation_id`, `bill_to_label`, `sessions_label` ; `options.bill_to` = `Funders::all()`)
- Modify: `tms/app/Modules/Marches/Billing/BillingView.php` (aperçu : `recipient_label` par facture)
- Modify: `tms/app/Modules/Marches/Blocks/SessionCommitmentBlock.php` (`order` par `OrderSessions::orderOfSessions` ; `bill_to` ; `session_due: ?{state, label}` — « Forfait dû », « Indemnité due : 1 600,00 € » ; `funding_plan` null pour un lot `session`)
- Modify: `tms/resources/js/components/marches/lots-editor.tsx` (unité `session` → « Sessions prévues », « Indemnité d'annulation (%) », champ taux masqué sinon), `orders.tsx` (lot `session` : « Sessions commandées », liste multi-sessions par la recherche existante `…/sessions/search`, retrait ; tout lot : « Facturé à » avec l'acheteur par défaut), `billing-section.tsx` (aperçu groupé par destinataire, lignes forfait/indemnité), `session-commitment-block.tsx`
- Test: `tms/tests/Feature/Marches/CommitmentPagesTest.php`, `BlocksTest.php`, `CommitmentBillingPagesTest.php`

**Interfaces:**
- Consumes: tâches 2, 4, 6, 7, 8.

- [ ] **Step 1: Write the failing tests** — page `marches/show` : props d'un lot `session` (`sessions` 22, `cancellation_rate` `'10'`, `consumption.sessions_label`) et d'un bon (`session_ids`, `bill_to_label` « CPAM de Meurthe-et-Moselle ») ; bloc `marches.session` d'une session annulée facturable : `session_due.label` = `'Indemnité due : 1 600,00 €'`, `order.number` = `'BC-S1'`, `bill_to` ; requêtes de la page en nombre fixe (tms-query-budget, 1 vs 3 bons).
- [ ] **Step 2: Run** `php artisan test --filter='CommitmentPagesTest|BlocksTest|CommitmentBillingPagesTest'` → FAIL.
- [ ] **Step 3: Implement** contrôleurs et composants React (libellés dans le ton des écrans Marchés, tokens `DESIGN.md`).
- [ ] **Step 4: Run tests** + `docker compose run --rm vite sh -c "npm run lint && npm run types"` → PASS.
- [ ] **Step 5: Commit** — `feat: session lot screens on commitment, orders, billing and session block`

### Task 10: Documentation

**Files:**
- Modify: `tms/docs/marches.md` (lot au forfait par session, bons multi-sessions, « Facturé à », indemnité, dossiers facturés par le marché, mode « Par dossier » refusé)
- Modify: `tms/docs/admin.md` § 28 (unité « Session (forfait) », motif « Annulée par le commanditaire » coché, case du référentiel)
- Modify: `tms/docs/data-dictionary.md` (`commitment_lots.sessions`, `cancellation_rate` ; `commitment_orders.sessions`, `bill_to_organisation_id` ; nouvelle table `commitment_order_sessions` ; `meta.unit = session`, `meta.billable_cancellation`)
- Modify: `tms/CHANGELOG.md` sous `[Non publié]` (Ajouté / Modifié)
- Modify: `tms/app/Modules/Marches/CLAUDE.md` (puce « Forfait par session (MOAIJ) » : `SessionDues`, clés, `OrderSessions`, `MarketSessions` / `InvoicedElsewhere::registerSessions`, verrous) ; `tms/app/Modules/Finance/CLAUDE.md` (registre des sessions de `InvoicedElsewhere`, `market_billed` du dossier)

- [ ] **Step 1: Write** les sections ci-dessus (français, sans données personnelles).
- [ ] **Step 2: Verify** `php artisan test tests/Arch` et les tests Marches/Finance touchés par les tâches 1 à 9 (ciblés, un dossier à la fois) → PASS.
- [ ] **Step 3: Commit** — `docs: session flat pricing in Marches`

---

## Décisions prises en lisant le code (à relire)

- **Facturé ailleurs par session, pas par dossier** : Marches ne lit pas les inscriptions d'un dossier ; Finance, qui a déjà les `session_id` des inscriptions (`Sessions\Public\Billing::dossiers`), demande au registre quelles **sessions** sont facturées par un marché et en déduit le dossier entier (§ 6 de la spec laisse la forme libre).
- **« Facturé à » sur tout bon** : la spec (§ 4.3, « familles autres que l'heure comprises ») groupe toutes les familles par destinataire ; § 5 bis 2 ne restreint que le multi-sessions. Champ nul par défaut : rien ne change pour les marchés existants. Choix parmi les financeurs (`Crm\Public\Funders`), comme l'acheteur.
- **Bons multi-sessions** : sessions d'un bon = `commitment_order_sessions` ∪ `training_session_id` (`OrderSessions`), ce qui couvre un lot passé à l'unité « session » avec d'anciens bons M2 sans recopie ni verrou d'unité. Lignes de la table supprimées physiquement (index unique total sur la session) quand on retire la session ou supprime le bon.
- **Famille de facturation** : forfaits et indemnités sortent par l'action existante « places » (`kind = places`) ; `BillingView::ACTIONS` inchangé.
