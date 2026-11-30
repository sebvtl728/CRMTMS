# Plan : Finance › Financeurs

Spec : `docs/superpowers/specs/2026-11-30-finance-financeurs-design.md`. TDD : test d'abord, puis code ; tests ciblés verts avant chaque commit.

## Tâche 1 — Données

- Migration `2027_02_05_000001_add_funder_kind_to_organisation_types` : `meta.funder_kind` (`opco`/`public`) par organisme ; seeder `CapFormationReferenceSeeder` idem.
- Migration `2027_02_05_000002_create_funder_profiles_table` (+ RLS) ; migration `..._000003_grant_funders_rights` inutile : `PermissionSync` accorde les nouveaux défauts.
- Modèle `Finance\Funders\FunderProfile` (`BelongsToTenant`, `Auditable`, `$auditPersonal`), alias morph.
- Permissions `finance.funders.view|manage` (sans périmètre), défauts admin + direction.
- Tests : `FunderProfileTest` (RLS, audit sans valeur personnelle).

## Tâche 2 — Services publics des autres modules

- `Crm\Public\Funders` : `types`, `all`, `ensure`, `markAsFunder`, `officialOpcoLabels`, `isFunder`.
- `Sessions\Public\Billing::agreedByFunders`, `fundingsOfFunder` ; registre `Sessions\Public\FunderDefaults` + `funder_defaults` dans les options des financements.
- Tests : `CrmFundersTest`, `BillingFundersTest`, `FunderDefaultsTest`.

## Tâche 3 — Finance

- `FunderBalances::of` (3 requêtes), `FunderProfiles` (lecture groupée, écriture validée), `FunderCatalogue` (+ `prefill`), `PaymentTerms`.
- Report : `InvoiceValidator` (échéance), `InvoicePdf` (mention), `InvoiceRecipient::current` (e-mail), `InvoiceDrafts` (Chorus), rappel des pièces sur la page facture.
- Tests : `FunderBalancesTest` (+ budget), `FunderRulesCarryTest`, `FunderCatalogueTest`.

## Tâche 4 — Écrans

- `FunderController` (index, show, update, store, prefill) + routes + menu.
- Pages `finance/funders/index.tsx`, `finance/funders/show.tsx` ; `funding-section.tsx` applique `funder_defaults` ; page facture : rappel des pièces.
- Tests : `FunderPagesTest` (droits, filtres, 404).

## Tâche 5 — Finitions

- `docs` : `finance.md` (§ Financeurs), `admin.md` (droits), `data-dictionary.md`, `CHANGELOG.md` `[Non publié]`, CLAUDE.md (section Finance).
- pint, phpstan, lint, types, build ; tests ciblés + `tests/Arch` ; vérification navigateur ; PR.
