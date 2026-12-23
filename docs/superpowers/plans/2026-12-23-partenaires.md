# Partenaires (sous-traitants et revendeurs) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** CRM › Partenaires : formations partenaires (tarifs) et mouvements avec marge prévue/réelle, rapport, carte du tableau de bord mois/direction, bloc d'accueil, bloc de fiche, droits.

**Architecture:** Sous-dossier `tms/app/Modules/Crm/Partners/` (module Crm : pas de nouveau module). Deux tables tenant + RLS. Calcul pur `PartnerMargin` (brick/math) ; sommes en SQL par `PartnerSaleListQuery` (même source pour liste, export, carte, accueil, bloc de fiche). Carte ajoutée au registre `Crm\Dashboard\Indicators`.

**Tech Stack:** Laravel 12, PHP 8.4, PostgreSQL 17 (RLS), Inertia + React 19 / TS, shadcn, Pest.

**Spec:** `docs/superpowers/specs/2026-12-23-partenaires-sous-traitants-revendeurs-design.md`

## Global Constraints

- Toute table : `tenant_id uuid not null`, `Rls::enable`, modèle `BelongsToTenant`, UUID v7 (`HasUuids`), `softDeletes`, `Auditable` (`notes` dans `$auditPersonal`). Skill `tms-new-table`.
- Migrations après `2027_02_28_000060_…` : `000061`, `000062` ; jouées avec `--database=pgsql_owner`.
- Montants en centimes entiers (`bigint`), `brick/math` demi supérieur (`RoundingMode::HALF_UP`), jamais de float ; taux en points de base (`int`, 0–10 000).
- Listes métier = référentiels (`reference_items`, `ReferenceUsage::register`) ; drapeau `meta.partner` = `subcontractor` | `reseller`, jamais un libellé ni un code lu par le code.
- `direction` (`subcontracting`|`resale`), `share_mode` (`amount`|`percent`), `invoiced_by` (`us`|`partner`) : CHECK SQL, constantes de classe (modes de calcul, pas des listes métier).
- Dates métier : jours de Paris (`performed_on` date).
- Droits : `crm.partners.view` (à périmètre), `crm.partners.manage` (à périmètre ; formations partenaires = périmètre « Tout ») ; aucun test sur un nom de rôle.
- Interface en français ; `DESIGN.md` (pas de `font-medium`, pas de majuscules espacées, tokens seulement). CSV `;`, montants français.
- Erreurs affichées : `UserFacingHttpException` ou validation.
- Commits en anglais conventionnels, tests verts avant chaque commit. Tests ciblés (`--filter`), jamais toute la suite ; skill `tms-worktree-tests` (base isolée).

## Review Focus

1. Taux de marge avec dénominateur nul (part 0 et frais 0) → affiché « — », pas de division par zéro (Task 3).
2. Pourcentage donnant des demi-centimes (ex. 33,33 % de 100,01 €) → arrondi demi supérieur identique en PHP et en SQL (Task 3, test de concordance).
3. Mouvement hors périmètre (commercial « Ses fiches » sur le mouvement d'un autre ; responsable DAS d'un autre DAS) → 404 à l'URL directe, absent de la liste, de la carte et de l'export (Task 4, Task 6).
4. Formation partenaire utilisée puis modifiée → les mouvements gardent leurs valeurs copiées ; suppression refusée si utilisée, archivage à la place (Task 5).
5. Revente facturée par le revendeur : saisie du montant reçu supérieur au prix → refus de validation (part réelle négative interdite) (Task 6).

---

### Task 1: Référentiels (unité, rôle Revendeur, drapeau meta.partner)

**Files:**
- Modify: `tms/app/Modules/Core/References/ReferenceList.php` (case `PartnerUnit = 'partner_unit'`, groupe 'Commercial', libellé « Unités de prix des partenaires », description « Unité du prix d'une formation partenaire (jour, stagiaire, forfait). » ; `hasPartner(): bool` = `OrganisationType`)
- Modify: `tms/app/Modules/Core/References/CapFormationReferenceSeeder.php` (`partner_unit` => Jour, Stagiaire, Forfait ; `organisation_type` + « Revendeur » ; meta `partner` = `subcontractor` pour Sous-traitant, `reseller` pour Revendeur)
- Modify: `tms/app/Modules/Core/References/ReferenceController.php` (`has_partner`, règle `meta.partner` => `nullable|in:subcontractor,reseller`, écriture comme `prescriber` : vide = clé retirée)
- Modify: `tms/resources/js/pages/admin/references/index.tsx` (select « Partenaire » : Aucun / Sous-traitant / Revendeur, à côté du champ prescripteur)
- Create: `tms/database/migrations/2027_02_28_000061_add_partner_roles_to_organisation_types.php` (par organisme, `eachTenant` copié de `2027_02_06_000001` : insère « Revendeur » (code `revendeur`, position max+1) s'il manque ; pose `meta.partner` sur codes `sous-traitant`/`revendeur` sans `partner` ; insère les 3 valeurs `partner_unit` si la liste est vide)
- Create: `tms/app/Modules/Crm/Partners/PartnerRoles.php`
- Test: `tms/tests/Feature/Crm/Partners/PartnerRolesTest.php`

**Interfaces:**
- Produces: `PartnerRoles::organisationIds(?string $kind = null): list<string>` (entreprises vivantes portant un type à `meta.partner`, `$kind` = `subcontractor`|`reseller`) ; `PartnerRoles::options(): list<array{id: string, name: string, kinds: list<string>}>`.

- [ ] **Step 1: tests** — `it('flags the seeded partner roles')` : après le seeder, `ReferenceItem` `organisation_type` « Sous-traitant » a `meta['partner'] === 'subcontractor'`, « Revendeur » `'reseller'` ; `partner_unit` a 3 valeurs. `it('lists organisations by partner kind')` : entreprise A Sous-traitant, B Revendeur, C cliente → `organisationIds('reseller') === [B]`, `organisationIds()` contient A et B, pas C. `it('saves the partner flag from the references screen')` : PUT de l'admin avec `meta.partner = 'reseller'` puis `''` → posé puis retiré.
- [ ] **Step 2:** lancer `--filter=PartnerRolesTest` → FAIL.
- [ ] **Step 3:** implémenter (fichiers ci-dessus) ; jouer la migration `pgsql_owner`.
- [ ] **Step 4:** `--filter=PartnerRolesTest` et `--filter=ReferenceListTest` (ou tests du référentiel existants) → PASS.
- [ ] **Step 5:** commit `feat: partner roles and units reference lists`.

### Task 2: Tables et modèles

**Files:**
- Create: `tms/database/migrations/2027_02_28_000062_create_partner_offers_and_sales.php`
- Create: `tms/app/Modules/Crm/Partners/PartnerOffer.php`, `PartnerSale.php`
- Modify: `tms/app/Modules/Crm/CrmServiceProvider.php` (`registerReferenceUsage` : `Das` sur `partner_offers.das_id` et `partner_sales.das_id`, `PartnerUnit` sur `partner_offers.unit_id` ; `TrainingUsage::register('partner_offers', …)` ; `LinkedData::register('crm.partner_sales', …)` client entreprise ou personne)
- Test: `tms/tests/Feature/Crm/Partners/PartnerTablesTest.php`

Colonnes exactement selon spec § 5.2 et § 5.3, plus : `partner_offers.invoiced_by` (défaut `us`), `partner_offers.archived_at timestampTz null`. FK : `organisation_id` (offre) → `organisations` ; `partner_offer_id` → `partner_offers` ; `organisation_id`/`person_id`/`quote_id` (vente) → tables du Crm, `nullOnDelete` interdit (suppression logique seulement, FK simple) ; `responsible_user_id` → `users` null. Index : `(tenant_id, performed_on)`, `partner_offer_id`, `organisation_id`, `person_id`.

CHECK :
- `direction in ('subcontracting','resale')`, `share_mode in ('amount','percent')`, `invoiced_by in ('us','partner')` sur les deux tables ;
- `(share_mode = 'amount' and share_amount_cents is not null and share_rate_bp is null) or (share_mode = 'percent' and share_rate_bp is not null and share_amount_cents is null)` ;
- `share_rate_bp between 0 and 10000`, montants `>= 0`, `quantity > 0` ;
- vente : `not (organisation_id is not null and person_id is not null)` ;
- `direction = 'resale' or invoiced_by = 'us'` (offre ; la vente porte `invoiced_by`, copiée, avec le même CHECK via une colonne `direction` copiée aussi sur `partner_sales`).

**Interfaces:**
- Produces: `PartnerOffer` (relations `partner()`, `das()`, `unit()`, `sales()`; constantes `SUBCONTRACTING`, `RESALE`, `AMOUNT`, `PERCENT`, `US`, `PARTNER`) ; `PartnerSale` (relations `offer()`, `organisation()`, `person()`, `quote()`, `responsible()` ; `$auditPersonal = ['notes']`).

- [ ] **Step 1: tests** — un CHECK violé (mode `amount` sans montant) lève `QueryException` ; une offre et une vente créées sous le tenant A sont invisibles sous le tenant B ; supprimer (logiquement) une offre utilisée reste possible en base mais `TrainingUsage::isUsed` vrai pour sa formation ; `php artisan test tests/Arch` vert.
- [ ] **Step 2:** FAIL. **Step 3:** migration + modèles + enregistrements. **Step 4:** `--filter=PartnerTablesTest` puis `tests/Arch` → PASS.
- [ ] **Step 5:** commit `feat: partner offers and sales tables`.

### Task 3: Calcul de marge

**Files:**
- Create: `tms/app/Modules/Crm/Partners/PartnerMargin.php`
- Test: `tms/tests/Unit/Crm/PartnerMarginTest.php`, cas SQL dans `tms/tests/Feature/Crm/Partners/PartnerMarginSqlTest.php`

**Interfaces:**
- Produces: `PartnerMargin::of(string $quantity, int $unitPriceCents, string $shareMode, ?int $shareAmountCents, ?int $shareRateBp, int $feesCents, ?int $actualShareCents): array{sale_cents: int, planned_share_cents: int, share_cents: int, planned_margin_cents: int, margin_cents: int, actual: bool, markup_rate: ?string, margin_rate: ?string}` (pur, statique ; taux en chaîne « 33,3 » une décimale, null si dénominateur nul ; `share_cents`/`margin_cents` = réel si `actualShareCents` non nul) ; `PartnerMargin::forSale(PartnerSale $s): array` (même forme) ; `PartnerMargin::sql(): array{sale: string, share: string, margin: string}` expressions SQL sur alias `partner_sales` (round half up = `round(numeric)` PostgreSQL sur `numeric`).

Règles : prix = `quantity × unit_price` arrondi au centime ; part prévue = `quantity × share_amount` ou `prix × rate / 10 000`, arrondi ; marge = prix − part − frais ; taux de marque = marge / prix × 100 ; taux de marge = marge / (part + frais) × 100.

- [ ] **Step 1: tests** — `of('1', 150000, 'amount', 90000, null, 10000, null)` → sale 150000, share 90000, margin 50000, markup '33,3', margin_rate '50,0', actual false. `of('2', 180000, 'percent', null, 2500, 0, null)` → sale 360000, share 90000, margin 270000. `of('1', 100000, 'amount', 0, null, 0, null)['margin_rate'] === null`. `of('1', 10001, 'percent', null, 3333, 0, null)['share_cents'] === 3333` (demi supérieur). Réel : `of('1', 150000, 'amount', 90000, null, 10000, 95000)` → margin 45000, planned_margin 50000, actual true. SQL : pour 5 ventes variées, la somme `PartnerMargin::sql()['margin']` en base = somme de `forSale()`.
- [ ] **Step 2:** FAIL. **Step 3:** implémenter. **Step 4:** PASS. **Step 5:** commit `feat: partner margin calculation`.

### Task 4: Droits et visibilité

**Files:**
- Modify: `tms/app/Modules/Crm/Permissions.php` : `PARTNERS_VIEW = 'crm.partners.view'`, `PARTNERS_MANAGE = 'crm.partners.manage'` ; groupe `'Partenaires'` après « Chiffre d'affaires » ; libellés « Consulter les partenaires » / « Voir les formations partenaires, les mouvements, leurs marges et le rapport. », « Gérer les partenaires » / « Saisir les mouvements et leur réel ; avec le périmètre « Tout », gérer les formations partenaires. » ; `scoped()` += les deux ; `requires()` manage → view ; défauts : AdminOrganisme (via `all()`), Direction += les deux, ChargeRelations += les deux, ResponsableDas += view ; `defaultScopesFor` : ChargeRelations → `Own` pour les deux (Responsable DAS déjà `Das` par `scoped()`).
- Create: `tms/app/Modules/Crm/Partners/PartnerVisibility.php`
- Modify: `tms/app/Modules/Crm/CrmServiceProvider.php` (`Route::bind('partnerSale', …)` 404 hors périmètre de `crm.partners.view` ; `Route::bind('partnerOffer', …)`)
- Test: `tms/tests/Feature/Crm/Partners/PartnerVisibilityTest.php`

**Interfaces:**
- Produces: `PartnerVisibility::sales(Builder $q, User $user, string $permission = Permissions::PARTNERS_VIEW): Builder` (`Own` → `responsible_user_id = user`, `Das` → `das_id in CrmVisibility::followedDas($user)`, `All` → tout, aucun droit → rien) ; `PartnerVisibility::allows(PartnerSale $s, User $user, string $permission): bool` ; `PartnerVisibility::managesOffers(User $user): bool` (manage avec périmètre « Tout »).

- [ ] **Step 1: tests** — trois ventes (moi, autre, autre DAS) : chargé de relations (Own) voit 1 ; responsable DAS voit celles de son DAS ; direction voit 3 ; utilisateur sans droit 0 ; `GET` du détail d'une vente hors périmètre → 404. Arch : `PermissionSync` connaît les deux droits (test existant des libellés vert).
- [ ] **Step 2–4:** FAIL → implémenter → PASS (`--filter=PartnerVisibilityTest`, `--filter=DomainPermissionsTest`).
- [ ] **Step 5:** commit `feat: partner permissions and scopes`.

### Task 5: Formations partenaires (CRUD)

**Files:**
- Create: `tms/routes/crm-partners.php` (require dans `routes/web.php` après `crm-revenue.php`), `tms/app/Modules/Crm/Partners/PartnerOfferController.php`, `PartnerOfferRequest.php`
- Test: `tms/tests/Feature/Crm/Partners/PartnerOffersTest.php`

Routes (`auth`, préfixe `crm/partners`, nom `crm.partners.`) : `GET /` page (Task 7) ; `POST offers`, `PUT offers/{partnerOffer}`, `DELETE offers/{partnerOffer}` (manage + `managesOffers`, 403 sinon). Validation : `organisation_id` ∈ `PartnerRoles::organisationIds()`, `direction`, `invoiced_by` (forcé `us` en sous-traitance), `label` requis ≤ 200, `training_id` via `Trainings::find` (nullable), `das_id`/`unit_id` du référentiel actif, `unit_price` saisi en euros « 1 800,00 » analysé en centimes (réutiliser l'analyseur de montants existant des devis/Finance), `share_mode` + `share_amount` ou `share_rate` (« 25 » ou « 12,5 » → bp).

Suppression : si `sales()->exists()` → poser `archived_at` au lieu de supprimer (réponse 200 avec message « Formation archivée : des mouvements l'utilisent. »).

- [ ] **Step 1: tests** — création valide (1 800 €/jour, 25 %) stocke 180000 et 2500 ; entreprise non partenaire → erreur de validation `organisation_id` ; sous-traitance avec `invoiced_by=partner` stockée `us` ; chargé de relations (Own) → 403 ; modifier une offre ne change pas une vente existante ; supprimer une offre utilisée → archivée, non supprimée.
- [ ] **Step 2–4:** FAIL → implémenter → PASS. **Step 5:** commit `feat: partner offers management`.

### Task 6: Mouvements, réel, liste, totaux, export

**Files:**
- Create: `tms/app/Modules/Crm/Partners/PartnerSaleController.php`, `PartnerSaleRequest.php`, `PartnerActualRequest.php`, `PartnerSaleListQuery.php`, `PartnerSaleExport.php`
- Modify: `tms/routes/crm-partners.php`
- Test: `tms/tests/Feature/Crm/Partners/PartnerSalesTest.php`, `PartnerSalesQueryBudgetTest.php`

Routes : `POST sales`, `PUT sales/{partnerSale}`, `PUT sales/{partnerSale}/actual`, `DELETE sales/{partnerSale}` (manage + `PartnerVisibility::allows(…, PARTNERS_MANAGE)`) ; `GET export.csv` (view + `crm.export`, throttle `crm-export`).

À la création : copie de `direction`, `invoiced_by` (modifiable en revente seulement), `das_id`, `unit_price_cents`, `share_*` depuis l'offre si absents de la requête ; `responsible_user_id` = utilisateur par défaut. Client : `organisation_id` ou `person_id` (un seul), requis en sous-traitance.

Réel (`PartnerActualRequest`) : `actual_share` (euros) ou, si `direction = resale` et `invoiced_by = partner`, `received` (euros) → `actual_share_cents = sale_cents − received_cents`, refus si < 0 (« Le montant reçu dépasse le prix de vente. ») ; `actual_reference` ≤ 100 ; vider = retirer le réel.

**Interfaces:**
- Produces: `PartnerSaleListQuery::filters(array $input): array{from: string, to: string, direction: ?string, partner: ?string, organisation: ?string, person: ?string, offer: ?string, das: ?string, responsible: ?string}` (défaut : mois courant de Paris) ; `PartnerSaleListQuery::build(array $filters, User $user): Builder<PartnerSale>` (périmètre `PartnerVisibility::sales`, trié `performed_on desc`) ; `PartnerSaleListQuery::totals(Builder $q): array{count: int, sale_cents: int, share_cents: int, fees_cents: int, margin_cents: int, us_margin_cents: int, partner_margin_cents: int}` (une requête, `PartnerMargin::sql()`) ; `PartnerSaleListQuery::rows(Builder $q): list<array>` (chargement en lot de l'offre, du partenaire, du client ; `PartnerMargin::forSale`).

Export CSV : colonnes Date ; Sens ; Facturé par ; Partenaire ; Client ; Formation ; DAS ; Quantité ; Unité ; Prix de vente HT ; Part du partenaire HT ; Frais HT ; Marge ; Marge réelle (Oui/Non) ; Taux de marque ; Taux de marge ; N° facture partenaire — séparateur `;`, montants `1 800,00`, comme `QuoteExport`.

- [ ] **Step 1: tests** — création depuis une offre (2 jours × 1 800 €, 25 %, 100 € de frais) → ligne de liste : marge 2 600 € prévue ; saisie du réel 950 € → marge réelle, `actual` vrai ; revente facturée par le revendeur, reçu 1 300 € sur 1 500 € → `actual_share_cents = 20000` ; reçu 1 600 € → erreur ; filtres période/partenaire/sens ; `totals` = somme des lignes ; export : en-tête exact et une ligne `;` ; hors périmètre : PUT → 404 ; budget de requêtes : liste de 5 puis 30 ventes → même nombre de requêtes (skill `tms-query-budget`).
- [ ] **Step 2–4:** FAIL → implémenter → PASS. **Step 5:** commit `feat: partner sales, actuals, report and export`.

### Task 7: Écran CRM › Partenaires

**Files:**
- Modify: `PartnerSaleController::index` (ou contrôleur de page) : props `filters`, `rows`, `totals`, `offers` (liste des formations partenaires, archivées comprises marquées), `partners` (`PartnerRoles::options()`), `units`, `das`, `can` (`manage`, `manage_offers`, `export`) — clés de props pas en nom de table du Crm (`partner_rows`, `offer_rows` : test d'architecture)
- Create: `tms/resources/js/pages/crm/partners/index.tsx`, `tms/resources/js/components/crm/partner-sale-dialog.tsx`, `partner-offer-dialog.tsx`, `partner-actual-dialog.tsx`
- Modify: `tms/resources/js/components/app-sidebar.tsx` (entrée « Partenaires », icône lucide `Handshake` déjà importée ou `Network`, après « Chiffre d'affaires », droit `crm.partners.view`)
- Test: `tms/tests/Feature/Crm/Partners/PartnerPageTest.php`

Écran selon spec § 5.5 : onglets « Mouvements » / « Formations partenaires » ; filtres ; tableau + ligne de totaux ; marge non réelle suivie du libellé discret « prévue » ; dialogue de mouvement : choisir la formation partenaire pré-remplit prix, part, unité, DAS ; aperçu de marge en direct (calcul côté client identique en centimes entiers, `Math.round` sur entiers seulement après multiplication ; la valeur enregistrée vient du serveur) ; « Saisir le réel » : demande « Montant reçu du revendeur » si revente facturée par le revendeur, sinon « Part réelle du partenaire ».

- [ ] **Step 1: test** — `GET /crm/partners` : 200 avec composant `crm/partners/index` et props attendues pour la direction ; 403 sans `crm.partners.view` ; `can.manage_offers` faux pour un chargé de relations.
- [ ] **Step 2–4:** FAIL → implémenter → PASS ; puis `docker compose run --rm vite sh -c "npm run lint && npm run types && npm run build"` → vert.
- [ ] **Step 5:** commit `feat: partners screen`.

### Task 8: Tableaux de bord et fiche

**Files:**
- Create: `tms/app/Modules/Crm/Dashboard/Indicators/PartnerIndicators.php` (enregistré avec les autres indicateurs du Crm dans `CrmServiceProvider`, l. ~163)
- Create: `tms/app/Modules/Crm/Partners/PartnerSummary.php`
- Modify: `tms/app/Http/Controllers/DashboardController.php` (prop `partners` = `PartnerSummary::forMonth($user, now)` si `crm.partners.view`, sinon null), `tms/resources/js/pages/dashboard.tsx` (bloc « Partenaires ce mois-ci »)
- Modify: `CrmServiceProvider` : `FicheBlocks::register('organisation', 'crm.partner', …)` (formations du partenaire + marge de l'année de Paris, lien `/crm/partners?partner=<id>&from=…&to=…` ; null si pas partenaire ou sans droit)
- Test: `tms/tests/Feature/Crm/Partners/PartnerDashboardTest.php`

**Interfaces:**
- Consumes: `PartnerSaleListQuery::build/totals/rows`.
- Produces: carte `crm.partner_margin`, onglet `Indicator::MONTH`, libellé « CA partenaires », formule « Marge de CAP FORMATION (prix − part du partenaire − frais) des mouvements de la période, réelle sinon prévue ; ne s'additionne pas au CA signé », droit `PARTNERS_VIEW`, valeur `CENTS`, détail par partenaire, note « dont X facturés par l'organisme, Y par les partenaires », filtres DAS et responsable, lien `/crm/partners?from=&to=` ; `PartnerSummary::forMonth(User $user, CarbonImmutable $now): array{count: int, sale_cents: int, margin_cents: int, latest: list<array{id: string, performed_on: string, partner: string, label: string, margin_cents: int}>}` (5 derniers).

Note : le libellé de la note n'écrit pas « CAP FORMATION » en dur dans le code (produit multi-organismes) : « l'organisme ».

- [ ] **Step 1: tests** — deux ventes du mois (une `us`, une `partner`) + une du mois précédent → carte = somme des deux marges, détail par partenaire, note contient les deux montants ; filtre DAS restreint ; utilisateur sans droit : carte absente ; accueil : prop `partners.count === 2`, null sans droit ; fiche d'un partenaire : bloc présent avec ses formations ; fiche cliente : pas de bloc.
- [ ] **Step 2–4:** FAIL → implémenter → PASS (`--filter=PartnerDashboardTest`, `--filter=DashboardTest`).
- [ ] **Step 5:** commit `feat: partner margin on dashboards and fiche`.

### Task 9: RGPD, démo, documentation

**Files:**
- Modify: `CrmServiceProvider` (`FicheLinks::registerAnonymisation('crm.partner_sales', …)` : vide `notes` des ventes des personnes ; `registerMerge` : réattache `organisation_id`/`person_id` des ventes à la fiche gardée)
- Modify: données de démo du Crm (classe de démo existante du module, voir `Core/Platform/Demo`) : 2 formations partenaires (sous-traitance 1 800 €/jour 900 € ; revente 1 500 € 20 % facturée par le revendeur), 4 mouvements
- Modify: `tms/docs/crm.md` (section « Partenaires »), `tms/docs/admin.md` (référentiel « Unités de prix des partenaires », drapeau « Partenaire », droits), `tms/docs/data-dictionary.md` (deux tables), `tms/CHANGELOG.md` `[Non publié]`, `tms/app/Modules/Crm/CLAUDE.md` (section « Partenaires » : `PartnerMargin` seul calcul, `PartnerSaleListQuery` seule source, `meta.partner`)
- Test: `tms/tests/Feature/Crm/Partners/PartnerGdprTest.php`

- [ ] **Step 1: tests** — anonymiser une personne cliente d'une vente : montants gardés, `notes` nul ; fusion de deux entreprises : les ventes suivent la fiche gardée.
- [ ] **Step 2–4:** FAIL → implémenter → PASS. Puis pint, phpstan (`--memory-limit=1G`), `tests/Arch`, tous les tests `--filter=Partner`, lint/types/build.
- [ ] **Step 5:** commit `feat: partner GDPR, demo and docs`.
