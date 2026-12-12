# Marchés M4 — facturation au marché : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** facturer un engagement public selon son mode (par dossier, global par lot à l'heure, à la place, échéancier) depuis la page de l'engagement, sans double facturation, avec les références Chorus Pro.

**Architecture:** Finance garde la pièce (numéro, PDF figé, journal, immuabilité). Finance ouvre un espace `Finance\Public` (service `CommitmentInvoices` + registres `InvoicedElsewhere`, `CommitmentReferences`, `CommitmentDueCheck`) ; Marchés calcule les quantités et s'y déclare dans `boot()`. Finance n'importe jamais Marchés. Les parts Région facturées au marché sont marquées dans le tableau du dossier **avant** `BillingCalculator`, comme un financement « externe » sans avoir proposé.

**Tech Stack:** Laravel 12 / PHP 8.4, PostgreSQL 17 (RLS), Inertia + React 19 / TS, Pest, `brick/math`.

**Spec:** `docs/superpowers/specs/2026-12-11-marches-m4-facturation-design.md` (validée le 2026-12-12).

## Global Constraints

- Montants en centimes entiers (`brick/math`, arrondi demi supérieur), jamais de float ; heures en **minutes** entières.
- Jours et mois de Paris (`Europe/Paris`) ; mois au format `AAAA-MM`.
- Toute nouvelle table : `tenant_id uuid not null`, `BelongsToTenant`, `Rls::enable`, UUID v7, migration numérotée **après** `2027_02_18_000015_add_modules_to_quote_lines.php` (donc `2027_02_19_0000NN_…`), jouée par `pgsql_owner` (`tms-new-table`).
- Mode et unité lus par `meta` seulement : `commitment_billing_mode.meta.billing` ∈ `dossier|lot_hours|per_place|schedule` ; `pricing_unit.meta.unit` ∈ `hour|place|flat` ; `tender_role.meta.role` ∈ `solo|lead|member|subcontractor`.
- Frontières : Marchés importe `Finance\Public\*` seulement ; Finance n'importe jamais Marchés ; Sessions, Crm, Catalogue, Core, Connectors n'importent ni Finance ni Marchés (`ModuleBoundariesArchTest`).
- Messages utilisateur en français : `UserFacingHttpException` ou `ValidationException`.
- Requêtes en nombre fixe quel que soit le nombre de lots, sessions, stagiaires (`tms-query-budget`).
- Facture validée : immuable (déclencheurs existants) ; `Integrity::canonical` n'ajoute les nouvelles colonnes que si renseignées.
- Tests : `/private/tmp/claude-501/s/264134377055/scratchpad/t.sh <chemins> [--filter=…]` depuis `tms/` du worktree ; jamais deux suites à la fois.

## Review Focus

1. **Contractant qui absorbe la part Région** : un dossier mixte (Région au marché + stagiaire) → la part du stagiaire est inchangée, aucune facture de dossier ni d'avoir n'est proposée pour la Région. Test dans T2.
2. **Double facturation entre deux périodes** : facturer janvier puis janvier–février → février seul ; corriger une heure de janvier après validation → le delta part sur la facture suivante ; une quantité baissée à la main n'est jamais reproposée. Tests dans T4.
3. **Validation concurrente** : deux brouillons ne peuvent pas régler la même clé ; le second est refusé à la validation (409 français). Test dans T3.
4. **Retour arrière** : détacher un financement couvert par une facture de marché validée, ou repasser l'engagement en mode `dossier` → refus ; après un avoir total → permis. Test dans T6.
5. **Financement non accordé / mois ouvert / lot sans prix** : non facturés, signalés dans l'aperçu, aucune erreur 500. Tests dans T4 et T5.

---

### Task 1: Origine `commitment` et colonnes de rapprochement

**Files:**
- Create: `tms/database/migrations/2027_02_19_000001_add_commitment_invoices.php`
- Modify: `tms/app/Modules/Finance/Invoices/Invoice.php`, `InvoiceLine.php`, `InvoiceDrafts.php`, `InvoiceRows.php`, `InvoiceValidator.php`, `InvoiceAccess.php`, `InvoiceAnonymisation.php`, `FreeInvoices.php`, `tms/app/Modules/Finance/Integrity.php`
- Test: `tms/tests/Feature/Finance/CommitmentOriginTest.php`

**Interfaces:**
- Produces: `Invoice::ORIGIN_COMMITMENT = 'commitment'` ; `Invoice::isWithoutDossier(): bool` (vrai pour `free` et `commitment`, remplace les tests `isFree()` qui portent sur l'absence de dossier) ; colonnes `invoices.commitment_id uuid null` (sans FK : Finance ne nomme pas la table de Marchés), `invoices.commitment_label varchar(200) null` (mention « Marché n° … – lot … – période … ») ; `invoice_lines.match_key varchar(120) null`, `invoice_lines.match_quantity bigint null` (minutes ou places réglées par la ligne, quantité **calculée**).

- [ ] **Step 1: Test RED** — `it('stores a commitment-origin invoice without dossier')` : insérer une pièce `origin = commitment`, `dossier_id` nul, `commitment_id` renseigné → acceptée ; `origin = commitment` avec `dossier_id` → violation du CHECK. `it('keeps the hash of older invoices unchanged')` : `Integrity::canonical` d'une facture libre existante identique avant et après (pas de clé `commitment_id`, `match_key` si nul). `it('lets only an all-scope reader see a commitment invoice')` (`InvoiceAccess::allows`).
- [ ] **Step 2: Lancer** `t.sh tests/Feature/Finance/CommitmentOriginTest.php` → FAIL (colonne absente).
- [ ] **Step 3: Migration** : élargir les deux CHECK de `2027_01_25_000001_add_free_invoices.php` (`origin in ('dossier','free','commitment')`, `dossier_id is null` ⇔ `origin <> 'dossier'`), ajouter les colonnes ; index `invoice_lines (match_key)` partiel `where match_key is not null` ; index `invoices (commitment_id)` partiel. Ajouter `match_key`, `match_quantity` aux colonnes autorisées par le déclencheur `invoice_lines_immutable` ? **Non** : elles s'écrivent au brouillon seulement, figées ensuite comme le reste.
- [ ] **Step 4: Code** : chaque branche `isFree()` qui signifie « sans dossier » passe à `isWithoutDossier()` (`InvoiceDrafts` l. ~156, 249, 492 ; `InvoiceRows` ~97 ; `FreeInvoices::links/merge` ; `InvoiceAccess` ; `InvoiceAnonymisation` ; `InvoiceValidator` ~212) ; `Integrity::canonical` ajoute `commitment_id`, `commitment_label`, et par ligne `match_key`, `match_quantity` seulement si non nuls ; `InvoicePdf` affiche `commitment_label` sous les références Chorus.
- [ ] **Step 5: Lancer** le test + `tests/Feature/Finance` → PASS.
- [ ] **Step 6: Commit** `feat(finance): commitment invoice origin and match keys`.

### Task 2: Part Région « facturée au marché » sur le dossier

**Files:**
- Create: `tms/app/Modules/Finance/Public/InvoicedElsewhere.php`, `tms/app/Modules/Finance/Billing/Dossiers.php`
- Modify: `InvoiceDrafts.php`, `InvoiceValidator.php`, `DueBatch.php`, `InvoiceController.php`, `InvoiceRecipient.php`, `Plans/BillingPlans.php`, `Plans/BillingBlock.php`, `Invoices/Due.php`, `resources/js/…` (bloc de facturation du dossier)
- Test: `tms/tests/Feature/Finance/InvoicedElsewhereTest.php`

**Interfaces:**
- Produces: `InvoicedElsewhere::register(string $name, Closure $resolver)` où `$resolver(list<string> $fundingIds): array<string, string>` renvoie `funding_id => libellé` (« Marché n° … – lot … ») ; `InvoicedElsewhere::of(list<string>): array<string,string>` (union, une requête par résolveur) ; `InvoicedElsewhere::flush()` (tests) ; `Dossiers::one(string $id): ?array` et `Dossiers::many(list<string>): array` = `Billing::dossier(s)` + pour chaque financement listé : `external_billing = true`, `market_billed = <libellé>` (sinon `market_billed = null`).

- [ ] **Step 1: Test RED** avec un résolveur de test : `it('removes the market part from the dossier due without charging the contractor')` (dossier 1 000 € : Région 800 accordé payant directement + stagiaire 200 → lignes dues : stagiaire 200, aucune ligne Région) ; `it('proposes no credit note for a market part already invoiced on the dossier')` (facture Région validée **avant** le rattachement → aucun avoir proposé, la facture reste) ; `it('mentions the market on the contractor invoice')` (mention « Facturé au marché n° … » au lieu de « Part réglée par … ») ; `it('refuses to validate a dossier draft that became market-billed')` (409 `NOT_INVOICEABLE`) ; `it('applies the same rule to advances')`.
- [ ] **Step 2: Lancer** → FAIL.
- [ ] **Step 3: Code** : remplacer **tous** les appels Finance à `Billing::dossier(s)` (liste dans l'en-tête de ce task) par `Dossiers::one/many` ; dans `Due` (l. ~162, ~207, ~242) une part `market_billed` : due 0, **pas** de ligne d'avoir, mention « Facturé au marché … » ; `Due` expose `market_billed` par ligne pour l'écran.
- [ ] **Step 4: UI** : bloc de facturation du dossier : ligne du financement « Facturé au marché n° … » (sans bouton).
- [ ] **Step 5: Lancer** test + `tests/Feature/Finance tests/Arch` → PASS.
- [ ] **Step 6: Commit** `feat(finance): market-billed fundings leave the dossier due`.

### Task 3: Service public `CommitmentInvoices` et contrôle à la validation

**Files:**
- Create: `tms/app/Modules/Finance/Public/CommitmentInvoices.php`, `CommitmentDueCheck.php`, `CommitmentReferences.php`
- Modify: `InvoiceValidator.php`, `InvoiceDrafts.php` (`chorus()`), `tests/Arch/ModuleBoundariesArchTest.php`
- Test: `tms/tests/Feature/Finance/CommitmentInvoicesTest.php`

**Interfaces:**
- Produces:
  - `CommitmentInvoices::draft(User $by, array $header, list<array> $lines): Invoice` — `$header` : `commitment_id`, `company_id`, `recipient_id` (organisation), `buyer_reference`, `service_code`, `commitment_label`, `period_from`, `period_to`, `draft_key` (unique parmi les brouillons ouverts : `(commitment_id, draft_key)`, sinon `ValidationException` « Un brouillon est déjà ouvert pour … ») ; ligne : `label`, `description`, `quantity` (décimal string), `unit`, `unit_price_cents`, `vat_rate`, `match_key`, `match_quantity`, `cotraitant_id`. Droit : `finance.invoices.manage` au périmètre « Tout » (sinon 403).
  - `CommitmentInvoices::creditDraft(User $by, string $invoiceId, int $amountCents, string $label): Invoice`.
  - `CommitmentInvoices::settled(list<string> $commitmentIds): array<string, array<string, int>>` — `commitment_id => match_key => quantité réglée` (lignes des pièces **validées/envoyées**, avoirs déduits), une requête.
  - `CommitmentInvoices::documents(list<string> $commitmentIds): array<string, list<array{id, number, kind, status, total_ttc_cents, issued_on, period_from, period_to, draft_key, remaining_cents}>>` (deux requêtes, `Balances::of`).
  - `CommitmentInvoices::coversFunding(string $commitmentId, list<string> $matchKeys): bool` (pièce validée non annulée).
  - `CommitmentDueCheck::register(Closure $check)` — `$check(Invoice $draft): void` lève une exception 409 ; appelé par `InvoiceValidator` pour `origin = commitment` après le verrou du brouillon, avant `invoice_sequences`.
  - `CommitmentReferences::register(Closure $resolver)` — `$resolver(string $fundingId): ?array{buyer_reference: string, label: string}` ; `InvoiceDrafts::chorus()` l'utilise en priorité pour une facture de dossier à un financement (mode `dossier`) : `buyer_reference` et `commitment_label` (mention « Marché n° … – lot … » sur le PDF).
  - Arch : `MARCHES_FOREIGN_REFERENCE` autorise `Finance\\Public\\` ; nouveau test « keeps Finance free of any reference to Marches ».

- [ ] **Step 1: Test RED** : création d'un brouillon (en-tête, lignes, totaux) ; refus d'un second brouillon même `draft_key` ; `settled` déduit un avoir validé ; validation appelle le contrôle enregistré (un contrôle qui lève → 409, numéro non consommé) ; facture de dossier : `buyer_reference` pris de `CommitmentReferences` quand il répond ; arch : un fichier Finance qui importe `App\Modules\Marches\…` est détecté.
- [ ] **Step 2: Lancer** → FAIL.
- [ ] **Step 3: Code** (`FreeInvoices` réutilisé pour l'en-tête et les lignes libres ; `InvoiceTotals` pour les totaux).
- [ ] **Step 4: Lancer** test + `tests/Feature/Finance tests/Arch` → PASS.
- [ ] **Step 5: Commit** `feat(finance): public commitment invoicing service`.

### Task 4: Calcul Marchés — heures et places dues

**Files:**
- Create: `tms/app/Modules/Marches/Billing/BillableQuantities.php`, `tms/app/Modules/Sessions/Public/RealisedHours.php` (méthode ajoutée)
- Test: `tms/tests/Feature/Marches/BillableQuantitiesTest.php`, `tms/tests/Feature/Sessions/RealisedHoursUntilTest.php`

**Interfaces:**
- Consumes: `FundedEnrolments::forLots`, `Billing::fundingCoverage` (champ `status`), `CommitmentInvoices::settled`.
- Produces:
  - `RealisedHours::cumulativeUntil(list<string> $enrolmentIds, string $month, bool $closedOnly): array<string, int>` (minutes réalisées jusqu'à la fin du mois inclus ; `closedOnly` = seulement les mois clôturés de la session ; nombre fixe de requêtes).
  - `BillableQuantities::forCommitment(PublicCommitment $c, ?string $untilMonth): array{lots: array<string, list<array{session_id, session_label, match_key, unit: 'hour'|'place'|'flat', due_quantity: int, settled: int, trainees: list<array{enrolment_id, minutes}>}>>, warnings: list<string>}`. Clé `lot:<lotId>:session:<sessionId>:<hours|places|flat>`. `due_quantity` = cumul − réglé (peut être négatif pour les heures). Seuls les financements **accordés** ; non accordés → avertissement « N stagiaires non facturés : financement en attente » ; mois ouverts → « Mois non clôturé : … » ; lot sans prix → « Lot … sans prix unitaire ».
  - Places : entré = au moins une minute réalisée (tous mois) ; flat : 1 par lot dès la première entrée, clé `lot:<id>:flat`.

- [ ] **Step 1: Tests RED** : heures janvier puis janvier–février (février seul) ; heure corrigée après validation → delta sur la suivante (négatif possible) ; quantité baissée à la main → `settled` = quantité calculée, rien reproposé ; financement en attente exclu + avertissement ; mois ouvert exclu + avertissement ; place due à la première heure, abandon inchangé, inscrit sans heure non dû ; flat compté une fois ; budget de requêtes constant (1 lot × 1 session vs 3 lots × 4 sessions).
- [ ] **Step 2: Lancer** → FAIL.
- [ ] **Step 3: Code.**
- [ ] **Step 4: Lancer** test + `tests/Feature/Marches tests/Feature/Sessions/RealisedHours*` → PASS.
- [ ] **Step 5: Commit** `feat(marches): billable hours and places per lot`.

### Task 5: Facturer depuis l'engagement (lot, place, échéancier, solde, groupement)

**Files:**
- Create: `tms/database/migrations/2027_02_19_000002_create_commitment_installments_table.php` (crée aussi `public_commitments.company_id uuid null`, FK `companies`), `tms/app/Modules/Marches/Billing/{CommitmentBilling.php, Installment.php, InstallmentWriter.php, MarchesDueCheck.php}`
- Modify: `MarchesServiceProvider.php` (registres), `public_commitments` (`company_id uuid null`), `Todo/MarchesTodo.php`, `Http/CommitmentController.php`, routes
- Test: `tms/tests/Feature/Marches/CommitmentBillingTest.php`, `InstallmentsTest.php`

**Interfaces:**
- Produces:
  - Table `commitment_installments` : `id`, `tenant_id`, `commitment_id` FK, `label varchar(120)`, `due_on date`, `amount bigint null`, `percent numeric(5,2) null` (CHECK exactement un des deux), `position int`, `invoice_id uuid null`, timestamps, `Rls::enable`.
  - `InstallmentWriter::save(PublicCommitment, list<array>, User)` — somme ≤ montant maximum (refus « L'échéancier dépasse le montant maximum de l'engagement. ») ; montant maximum requis (« Saisissez le montant maximum de l'engagement pour un échéancier. ») ; une échéance facturée ne se modifie plus.
  - `CommitmentBilling::preview(PublicCommitment, array $input): array` et `::draft(PublicCommitment, array $input, User): Invoice` — `$input.kind` ∈ `period` (`from`, `to` mois), `places`, `installment` (`installment_id`), `balance`. Sous `lockForUpdate` de l'engagement. Une facture par lot (`period`/`places`), lignes par session ; `buyer_reference` = n° du bon de commande si toutes les lignes ont la même session avec un bon, sinon `reference` de l'engagement ; `service_code` = profil financeur (lu par `CommitmentInvoices`) ; `commitment_label` ; `company_id` de l'engagement (exigé : « Choisissez la société qui facture ce marché. »). Groupement `meta.role = lead` : aucune ligne co-traitée calculée, le brouillon permet d'en ajouter (lignes libres `cotraitant_id` parmi les membres) ; autres rôles : rien de plus.
  - Solde : consommé (`Consumption`) plafonné au montant maximum − Σ échéances facturées − factures de dossier validées des financements rattachés ; négatif → `creditDraft` en remontant les échéances (chacun ≤ reste de la pièce).
  - `MarchesDueCheck` (enregistré dans `CommitmentDueCheck`) : relit `BillableQuantities` sous verrou ; une ligne dont `match_quantity` dépasse le dû courant → 409 « Ces quantités viennent d'être facturées par une autre facture. Recalculez le brouillon. ».
  - `InvoicedElsewhere` : résolveur Marchés = financements accordés rattachés à un lot d'un engagement dont le mode n'est pas `dossier`. `CommitmentReferences` : n° de bon de commande / marché pour un financement d'engagement `dossier`.
  - « À traiter » : échéance `due_on <= aujourd'hui` sans `invoice_id` (responsable seulement).

- [ ] **Step 1: Tests RED** : un test par `kind` (montants exacts en centimes : ex. 37 h 30 × 18,50 €/h = 693,75 €) ; n° Chorus bon de commande vs marché ; société exigée ; groupement mandataire (ligne co-traitée ajoutée acceptée, membre inconnu refusé) ; validation concurrente (Review Focus 3) ; échéancier (% et montant, dépassement refusé, montant max absent refusé) ; solde négatif → deux avoirs ; « À traiter ».
- [ ] **Step 2: Lancer** → FAIL.
- [ ] **Step 3: Code.**
- [ ] **Step 4: Lancer** `tests/Feature/Marches tests/Feature/Finance tests/Arch` → PASS.
- [ ] **Step 5: Commit** `feat(marches): bill a commitment by lot, place, schedule or balance`.

### Task 6: Garde-fous de retour arrière

**Files:**
- Modify: `Links/FundingLinks.php` (`detach`, `attach` vers un autre lot, `setDossierLot`), `Commitments/CommitmentWriter.php` (`update` du mode, `deleteLot`, `delete`)
- Test: `tms/tests/Feature/Marches/BillingGuardsTest.php`

**Interfaces:**
- Consumes: `CommitmentInvoices::coversFunding`.
- Produces: refus « Ce financement figure sur une facture de marché validée : faites d'abord un avoir. » ; « Cet engagement a des factures validées : son mode de facturation ne change plus. ».

- [ ] **Step 1: Tests RED** (Review Focus 4) : détacher / changer de lot / mode → `dossier` refusés après facture validée ; permis après avoir total ; permis sur brouillon seulement (le brouillon devient invalide à la validation).
- [ ] **Step 2: Lancer** → FAIL. **Step 3: Code.** **Step 4: Lancer** `tests/Feature/Marches` → PASS.
- [ ] **Step 5: Commit** `feat(marches): lock links and billing mode once invoiced`.

### Task 7: Écrans, annexe PDF, documentation

**Files:**
- Create: `tms/resources/js/components/marches/billing-section.tsx`, `installments-editor.tsx`
- Modify: `tms/resources/js/pages/marches/show.tsx`, `Http/CommitmentController.php` (props `billing`), `Finance/Invoices/InvoicePdf.php` + `resources/views/documents/invoice.blade.php` (annexe stagiaires dans le **même** PDF), liste des factures (filtre « Origine : marché »), `tms/docs/marches.md`, `tms/docs/finance.md`, `tms/docs/data-dictionary.md`, `tms/CHANGELOG.md`, `tms/app/Modules/Marches/CLAUDE.md`, `tms/app/Modules/Finance/CLAUDE.md`
- Test: `tms/tests/Feature/Marches/CommitmentBillingPagesTest.php`

- [ ] **Step 1: Tests RED** : page engagement → prop `billing` (mode, pièces, brouillon ouvert, actions possibles, échéancier, avertissements) ; montants masqués sans lecture « Tout » des factures ; POST `marches/commitments/{c}/billing` → redirection vers le brouillon Finance ; annexe : le PDF d'une facture `period` contient les noms des stagiaires et leurs heures ; budget de requêtes de la page constant.
- [ ] **Step 2: Lancer** → FAIL. **Step 3: Code** (`DESIGN.md`, composants shadcn existants). **Step 4: Lancer** + front `lint`, `types`, `build`, pint, phpstan → OK.
- [ ] **Step 5: Commit** `feat(marches): billing section on the commitment page` puis `docs: Marches M4 billing`.
