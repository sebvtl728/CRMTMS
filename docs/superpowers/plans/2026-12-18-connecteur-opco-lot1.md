# Connecteur OPCO (API Convergence), lot 1 : suivi des contrats d'apprentissage et factures d'échéance — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** relier chaque contrat d'apprentissage d'Octopus (financement OPCO de son dossier) à son dossier OPCO par l'API Convergence, tenir à jour état, engagement et échéancier, facturer chaque échéance ouverte par une facture Finance inaltérable transmise par l'API, puis enregistrer le règlement quand l'OPCO a viré.

**Architecture :** un adaptateur isolé `Connectors\Opco` (client OAuth2 + `X-Api-Key`, DTO, centimes, erreurs françaises ; une classe de base et onze sous-classes d'une ligne) ; un nouveau module métier `Opco` (tables de suivi, appairage, synchronisation planifiée en jobs, brouillons, transmissions, règlements, bloc du dossier, « À traiter ») qui n'atteint Sessions et Finance que par des services publics, dont quatre nouveaux : `Sessions\Public\FundingUpdates`, `Finance\Public\InstalmentInvoices` (+ registres `InstalmentDueCheck` et `ValidatedInvoices`) et `Finance\Public\AutomaticPayments`. Une facture d'échéance est une **facture de dossier** (`origin = dossier`) au financement OPCO, reconnue par son `draft_key` ; le financement relié est déclaré « facturé ailleurs » (`InvoicedElsewhere`) pour sortir de la facturation ordinaire. Les établissements (SIRET émetteur) entrent dans `Core\Companies`.

**Tech Stack :** Laravel 12 / PHP 8.4, PostgreSQL 17 (RLS), `brick/math`, Redis/Horizon (jobs `TenantAwareJob`), Inertia + React 19 / TS + shadcn, Pest (`Http::fake`).

**Spec :** `docs/superpowers/specs/2026-12-18-connecteur-opco-design.md` (fait autorité ; périmètre = § 5, lot 1). Contrat de l'API : `cfadock-swagger-3.0.4.json` (dossier de notes `opco-api/`), aucun chemin ni champ hors de ce fichier. Notes de module à lire : `tms/app/Modules/Finance/CLAUDE.md`, `tms/app/Modules/Sessions/CLAUDE.md`, `tms/app/Modules/Marches/CLAUDE.md` (modèle de module).

**Tests :** chaque commande `pest <Filtre>` ci-dessous se lance **par la skill `tms-worktree-tests`**, depuis `tms/` du checkout principal, avec `W=/Users/sebastienveitl/Desktop/CRM/.claude/worktrees/opco-api-912e5e/tms` :

```bash
docker compose run --rm --no-deps -T -v "$W":/var/www/html -v "$PWD/vendor":/var/www/html/vendor \
  -v "$PWD/.env":/var/www/html/.env:ro app php artisan test --filter=<Filtre>
```

Tests ciblés seulement, jamais la suite complète ni deux suites à la fois. pint et phpstan par la même skill avant chaque commit ; `npm run lint && npm run types` pour les tâches React.

## Global Constraints

- Interface, messages, libellés et journaux visibles en **français** ; dates `JJ/MM/AAAA`, montants `1 000,50 €` (`Finance\Invoices\Money::format` côté Finance, `Sessions\Amounts::french` côté Opco).
- Montants en **centimes entiers** (`brick/math`). L'API parle en décimaux : conversion **uniquement** dans `Connectors\Opco\OpcoAmount` ; plus de deux décimales = erreur (`RoundingMode::UNNECESSARY`), jamais d'arrondi ; aucun `float` dans le métier.
- **Aucun secret** dans le dépôt, l'installateur, un journal, `connector_runs`, `audit_logs` ni une réponse Inertia : `client_id`, `client_secret`, `cfa_key` dans `ConnectorConfig::secrets` (`encrypted:array`) ; jeton OAuth en cache chiffré (`Crypt`), clé **préfixée par le tenant** `tenant:<id>:opco:<config id>:token:<16 hex>`, durée < 60 min.
- **Aucune donnée personnelle de l'apprenti** stockée par Opco (ni nom, ni date de naissance, ni NIR) ni écrite dans `connector_runs.summary|error`, les logs ou l'audit : numéros de dossier, d'échéance et de facture seulement.
- **Aucun nom d'OPCO, URL ou montant en dur dans le métier** : l'OPCO = fiche financeur du CRM (réglage du connecteur ou `Crm\Public\Funders::existing`), ses accès = réglages ; seuls les onze couples clé/libellé des sous-classes de connecteur sont écrits, vérifiés contre `Funders::officialOpcos()`.
- En-têtes de **chaque** appel : `EDITEUR: Octopus-ERP`, `LOGICIEL: Octopus-ERP`, `VERSION: <config('app.version')>`, `X-Api-Key: <cfa_key>`, `Authorization: Bearer <jeton>` (sauf l'appel du jeton).
- Clés de connecteur : `opco_` + clé officielle sans son préfixe `opco_` : `opco_afdas`, `opco_akto`, `opco_atlas`, `opco_constructys`, `opco_ocapiat`, `opco_2i`, `opco_cohesion_sociale`, `opco_ep`, `opco_mobilites`, `opco_sante`, `opco_opcommerce`.
- Aucun appel à l'API pendant une requête web **sauf** « Tester la connexion » et l'**aperçu de l'appairage manuel** (voir Review Focus 5) : tout le reste en jobs `TenantAwareJob` (`ShouldQueue`), réessais exponentiels sur 5xx / 429 / délai, aucun réessai sur 400 / 401 / 403.
- Frontières (`tests/Arch/ModuleBoundariesArchTest.php`) : `Connectors\Opco` n'importe aucun module métier (Core seulement) ; `Opco` n'atteint les autres modules que par `Sessions\Public\*`, `Finance\Public\*`, `Crm\Public\*`, `Connectors\Core\{ConnectorConfig,ConnectorRun,ConnectorRegistry}` et `Connectors\Opco\*` ; aucun module n'importe `Opco`.
- Migrations numérotées **après** `2027_02_23_000004_add_on_hold_to_candidature_status.php` (revérifier `ls tms/database/migrations | tail -1` au moment d'écrire) : `2027_02_24_000001` (établissements), `2027_02_24_000002` (brouillons d'échéance), `2027_02_24_000003` (tables Opco). Jouées par `php artisan migrate --database=pgsql_owner`. Skill **`tms-new-table`** pour chaque table : `tenant_id uuid not null`, `Rls::enable`, `BelongsToTenant`, UUID v7.
- Ne **pas** toucher `app/Modules/Core/Access` ni `resources/js/pages/admin/roles` : aucun nouveau droit. Opco réutilise `sessions.dossiers.view`, `sessions.dossiers.update`, `finance.invoices.manage`, `finance.invoices.view` (constantes dans `Opco\OpcoRights`, comme `Admissions` nomme `'sessions.dossiers.update'`) et `connectors.manage`.
- Finance reste inaltérable : aucune nouvelle donnée hachée, `Integrity::VERSION` inchangé ; les références OPCO vont dans `label` / `description` / `match_key` des lignes.
- UI : `DESIGN.md` (relire avant), composants shadcn existants, pas de couleur en dur, pas de graisse 500, pas de majuscules espacées.
- Requêtes en nombre fixe (skill **`tms-query-budget`**) pour le bloc OPCO, la liste « à relier », « À traiter » et la page facultative.

## Review Focus

1. **Deux échéances ouvertes en même temps pour le même financement** (premier branchement après la date de bascule, ou synchronisation en retard) : deux brouillons distincts, jamais une collision avec l'index `invoices_one_open_draft`. Test tâche 5 (`keeps one open draft per instalment, two instalments at once`).
2. **Échéance sans codification** (l'exemple de la spécification renvoie `"codification": ""`) : la clé de brouillon repose sur le **numéro** d'échéance, la ligne transmise garde `codificationEcheance: ""`. Tests tâches 2 (`keeps an empty codification as an empty string`) et 12 (`drafts an instalment whose codification is empty`).
3. **`dontMontantPedagogie` à 0 alors que `montantTotal` > 0** (exemple de la spécification) : la ligne « Pédagogie » vaut `montantTotal − dontMajorationRqth`, jamais 0 ; la somme des lignes = `montantTotal` (sinon l'OPCO renvoie l'erreur 1001). Test tâche 12 (`bills the total minus the RQTH as pedagogy when the pedagogy share is zero`).
4. **OPCO déjà réglé ou en instruction avant le branchement, puis notre propre facture transmise** (l'OPCO passe alors `montantEnCoursInstruction` > 0) : notre échéance reste « Transmise », jamais « Facturée hors Octopus ». Test tâche 12 (`keeps our transmitted instalment out of the outside-billed state`).
5. **Aperçu de l'appairage manuel** : seul appel synchrone hors test de connexion (délai 10 s) ; une réponse 404, 400 (DECA incohérent) ou une panne se lit en français sans rien relier, et rien de l'apprenti n'est stocké. Test tâche 10 (`previews without linking and stores nothing personal`).

---

### Task 1: Établissements d'une société (Core\Companies)

**Files:**
- Create: `tms/database/migrations/2027_02_24_000001_create_company_establishments.php` (modèle : `2027_02_18_000001_create_company_partner_logos.php`) : `id`, `tenant_id`, `company_id` (FK `companies`, cascade), `label` string(120), `siret` char(14), `address_line1`, `address_postal_code`, `address_city` (nullables), `uai` string(8) nullable (lot 2), `timestampsTz` ; unique (`tenant_id`, `siret`) ; `Rls::enable`.
- Create: `tms/app/Modules/Core/Companies/CompanyEstablishment.php` (`BelongsToTenant`, `HasUuids`, `Auditable`)
- Create: `tms/app/Modules/Core/Companies/CompanyEstablishments.php`
- Create: `tms/app/Modules/Core/Companies/CompanyEstablishmentController.php`
- Modify: `tms/routes/companies.php` (sous le groupe `admin.companies.` : `POST {company}/establishments`, `PUT {company}/establishments/{establishment}`, `DELETE {company}/establishments/{establishment}`)
- Modify: `tms/app/Modules/Core/Companies/CompanyController.php` (`edit` : prop `establishments` = `CompanyEstablishments::list`)
- Modify: `tms/resources/js/pages/admin/companies/edit.tsx` (section « Établissements » : tableau libellé / SIRET / ville, ajout, modification, suppression ; même mise en page que les logos partenaires)
- Test: `tms/tests/Feature/Core/CompanyEstablishmentsTest.php`

**Interfaces:**
- Produces: `CompanyEstablishments::list(string $companyId): list<array{id: string, label: string, siret: string, address_line1: ?string, address_postal_code: ?string, address_city: ?string, uai: ?string}>` ; `save(Company $company, array $data, ?CompanyEstablishment $current = null): CompanyEstablishment` (`App\Rules\Siret`, messages français) ; `delete(CompanyEstablishment $e): void` ; `static issuer(string $companyId, string $siret): ?array{label: string, siret: string, address: ?string}` (le siège = la société elle-même si `$siret === $company->siret`, libellé « Siège »).

- [ ] **Step 1: Write the failing tests**

```php
it('adds, changes and removes an establishment of a company', function () { /* admin companies.manage : POST puis PUT puis DELETE ; assertDatabaseHas / Missing */ });
it('refuses an invalid or duplicate SIRET', function () {
    // 422 ['siret' => 'Indiquez un SIRET valide (14 chiffres).'] ; doublon : 'Ce SIRET est déjà celui d\'un établissement.'
});
it('recognises the issuer of an invoice by its SIRET, the head office included', function () {
    expect(CompanyEstablishments::issuer($company->id, '98765432400019'))->toMatchArray(['label' => 'Mayenne', 'siret' => '98765432400019'])
        ->and(CompanyEstablishments::issuer($company->id, $company->siret)['label'])->toBe('Siège')
        ->and(CompanyEstablishments::issuer($company->id, '12345678900011'))->toBeNull();
});
it('keeps the establishments of another organisme out of reach (RLS)', function () { /* autre tenant : list() vide, PUT 404 */ });
it('forbids the establishments to a user without companies.manage', function () { /* 403 */ });
```

- [ ] **Step 2: Run to verify they fail** — `pest CompanyEstablishmentsTest` → FAIL (table / classe absentes).
- [ ] **Step 3: Migration, modèle, service, contrôleur, routes** (`Route::bind` de `establishment` limité à la société de la route, 404 sinon).
- [ ] **Step 4: Section React** dans `edit.tsx` (Dialog shadcn existant, `useForm` Inertia).
- [ ] **Step 5: Run** — `pest CompanyEstablishmentsTest` puis `pest CompaniesTest` → PASS ; `npm run lint && npm run types`.
- [ ] **Step 6: Dictionnaire** — `tms/docs/data-dictionary.md` : table `company_establishments`.
- [ ] **Step 7: Commit** — `feat: establishments of a company (SIRET per site)`

---

### Task 2: Adaptateur OPCO — montants, états et objets de données

**Files:**
- Create: `tms/app/Modules/Connectors/Opco/OpcoAmount.php`
- Create: `tms/app/Modules/Connectors/Opco/OpcoDossierState.php` (enum string : `TRANSMIS`, `EN_COURS_INSTRUCTION`, `ENGAGE`, `ANNULE`, `REFUSE`, `RUTPURE`, `SOLDE`)
- Create: `tms/app/Modules/Connectors/Opco/OpcoInvoiceState.php` (enum string : `TRANSMIS`, `EN_COURS_REGLEMENT`, `REGLE`, `BLOQUE`, `REFUSE`, `ANNULE`, `RELANCE`)
- Create: `tms/app/Modules/Connectors/Opco/Data/{DossierStateRow,OpcoDossier,OpcoInstalment,InvoiceStateRow,InvoiceLinePayload,InvoicePayload}.php` (classes `final readonly`)
- Test: `tms/tests/Unit/Connectors/OpcoDataTest.php`, fixture `tms/tests/Fixtures/opco/dossier-v2.json` et `factures-etats.json` (copiés des exemples de la spécification 3.0.4, **sans** donnée réelle : noms factices)

**Interfaces:**
- Produces:
  - `OpcoAmount::cents(int|float|string $value): int` (via `BigDecimal::of((string) $value)->toScale(2, RoundingMode::UNNECESSARY)`, `\InvalidArgumentException` « Montant OPCO illisible : … » sinon) ; `OpcoAmount::decimal(int $cents): string` (`"1000.50"`).
  - `OpcoDossierState::label(): string` : Transmis, En cours d'instruction, Engagé, Annulé, Refusé, Rompu, Soldé ; `OpcoInvoiceState::label()` : Transmise, En cours de règlement, Réglée, Bloquée, Refusée, Annulée, Relancée. `tryFrom` pour tout texte inconnu → affiché tel quel par l'appelant.
  - `DossierStateRow(string $numeroInterne, ?string $numeroExterne, ?string $numeroDeca, string $etat)`.
  - `OpcoDossier(string $numeroInterne, ?string $numeroExterne, ?string $numeroDeca, string $etat, ?int $engagementCents, array $apprentice /* {last_name, usage_name, first_name, birth_date Y-m-d} */, ?string $employerSiret, ?string $employerName, ?string $contractStartsOn, ?string $contractEndsOn, list<OpcoInstalment> $instalments, list<array{nature: string, total_cents: int}> $annexFees)` + `static fromApi(array $json): self`. Les champs de l'apprenti ne vivent qu'en mémoire (jamais sérialisés par l'adaptateur).
  - `OpcoInstalment(int $numero, string $codification, ?string $opensOn, ?string $startsOn, ?string $endsOn, int $totalCents, int $pedagogyCents, int $rqthCents, int $paidCents, int $pendingCents, ?string $siretCfa)` ; `opensOn` = partie date de `dateOuverture` lue en `Europe/Paris`.
  - `InvoiceStateRow(string $numeroInterneFacture, string $referenceFactureCfa, int $amountCents, string $etat, ?string $referenceVirement, ?string $paidOn, ?string $comment)`.
  - `InvoiceLinePayload(string $numeroDossier, string $numeroDeca, int $numeroEcheance, string $codificationEcheance, string $nature /* PEDAGOGIE|MAJORATION_RQTH */, int $quantite, int $amountCents)` ; `InvoicePayload(string $numero, string $dateEmission /* ISO 8601 +01:00 */, int $totalCents, string $siretEmetteur, string $ibanEmetteur, list<InvoiceLinePayload> $lines)` + `toJson(): string`.

- [ ] **Step 1: Write the failing tests**

```php
it('converts the API decimals to cents without rounding', function () {
    expect(OpcoAmount::cents(1000.5))->toBe(100050)->and(OpcoAmount::cents('0'))->toBe(0)
        ->and(fn () => OpcoAmount::cents(10.005))->toThrow(InvalidArgumentException::class)
        ->and(OpcoAmount::decimal(100050))->toBe('1000.50');
});
it('reads a v2 dossier of the specification', function () {
    $d = OpcoDossier::fromApi(opcoFixture('dossier-v2'));
    expect($d->numeroExterne)->toBe('2020-CAPP-0001')->and($d->engagementCents)->toBe(100050)
        ->and($d->instalments[0]->totalCents)->toBe(100050)->and($d->instalments[0]->pendingCents)->toBe(100050)
        ->and($d->instalments[0]->opensOn)->toBe('2021-02-01')->and($d->instalments[0]->siretCfa)->toBe('98765432400019');
});
it('keeps an empty codification as an empty string', fn () => expect(OpcoDossier::fromApi(opcoFixture('dossier-v2'))->instalments[0]->codification)->toBe(''));
it('writes the invoice amounts as JSON numbers with two decimals, never floats', function () {
    $json = (new InvoicePayload('FAC-2027-00001', '2027-03-01T00:00:00+01:00', 100050, '98765432400019', 'FR7630001007941234567890185', [new InvoiceLinePayload('2020-CAPP-0001', '0102030405', 1, '', 'PEDAGOGIE', 1, 100050)]))->toJson();
    expect($json)->toContain('"montantTotal":1000.50')->toContain('"montant":1000.50')->toContain('"codificationEcheance":""')->toContain('"quantite":1');
});
it('labels every state in French and leaves an unknown one to the caller', function () {
    expect(OpcoDossierState::from('RUTPURE')->label())->toBe('Rompu')->and(OpcoDossierState::tryFrom('NOUVEAU'))->toBeNull();
});
```

- [ ] **Step 2: Run** — `pest OpcoDataTest` → FAIL.
- [ ] **Step 3: Implement.** `toJson()` : `json_encode` avec chaque montant sous la forme du marqueur `"__dec:<OpcoAmount::decimal>"`, puis `preg_replace('/"__dec:(-?\d+\.\d{2})"/', '$1', …)` : un nombre JSON exact sans passer par un `float`.
- [ ] **Step 4: Run** — `pest OpcoDataTest` → PASS.
- [ ] **Step 5: Commit** — `feat: OPCO adapter data objects and cents conversion`

---

### Task 3: Adaptateur OPCO — client HTTP (jeton, en-têtes, pagination, multipart, erreurs)

**Files:**
- Create: `tms/app/Modules/Connectors/Opco/OpcoApiUrl.php` (règle de validation : `https`, hôte public, chemin facultatif — l'URL d'exemple est `https://apiopco.opcoserveur.fr/ApiEchangeCFA` ; reprendre `Ai\AiBaseUrl::parse` sans l'option réseau local ; `HostPolicy::violation($ips, strict: true)`)
- Create: `tms/app/Modules/Connectors/Opco/OpcoClient.php`
- Create: `tms/app/Modules/Connectors/Opco/OpcoFailed.php` (`RuntimeException`, message français, `public bool $configuration` vrai pour 401/403/réglage incomplet)
- Create: `tms/app/Modules/Connectors/Opco/OpcoRetryLater.php` (`RuntimeException`, `public ?int $retryAfter`)
- Modify: `tms/app/Modules/Connectors/ConnectorsServiceProvider.php` (`singleton(OpcoClient::class)`)
- Test: `tms/tests/Feature/Connectors/OpcoClientTest.php`

**Interfaces:**
- Consumes: DTO de la tâche 2 ; `HostPolicy::resolve|violation|pinned` (`Connectors/Core/HostPolicy.php:42,89,69`) ; mécanique de jeton de `Mail365/GraphMailClient.php:70-124`.
- Produces (`OpcoClient`, chaque méthode lève `OpcoFailed` ou `OpcoRetryLater`) :
  - `public const TIMEOUT_SECONDS = 30; public const PREVIEW_TIMEOUT_SECONDS = 10; public const MAX_PAGES = 200; public const EDITOR = 'Octopus-ERP'; public const SOFTWARE = 'Octopus-ERP';`
  - `static cacheKey(ConnectorConfig $c): string` ; `token(ConnectorConfig $c, bool $fresh = false): string` (POST `settings.token_url`, formulaire `grant_type=client_credentials`, `client_id`, `client_secret`, `scope` = `settings.scope` ou `.default`).
  - `status(ConnectorConfig $c): string` (`GET /v1/status`, `healthy|degraded|unhealthy`).
  - `cfaKeyExpiresOn(ConnectorConfig $c, string $siren): ?string` (`GET /v2/cfakeyinfo?siren=&XAPIKEY=` — paramètres de requête imposés par la spécification ; réponse 300 → `OpcoFailed` « Clé CFA introuvable pour le SIREN … »).
  - `dossierStates(ConnectorConfig $c, ?string $modifiedSince): \Generator<DossierStateRow>` (`GET /v2/dossiers/etats`, `dateModification`, `numeroPage` de 1 tant que lus < `total` et `count` > 0, au plus `MAX_PAGES`).
  - `dossier(ConnectorConfig $c, ?string $numeroInterne, ?string $numeroExterne = null, ?string $numeroDeca = null, int $timeout = self::TIMEOUT_SECONDS): ?OpcoDossier` (`GET /v2/dossiers` ; 404 → `null`).
  - `sendInvoice(ConnectorConfig $c, InvoicePayload $p, string $pdf, string $fileName): string` (`POST /v1/factures` multipart `facture` = `$p->toJson()`, `fichier` = PDF ; rend `numeroInterneFacture`).
  - `invoiceStates(ConnectorConfig $c, ?string $modifiedSince): \Generator<InvoiceStateRow>` (`GET /v2/factures/etats`, même pagination, tableau `factures`).
- Traduction des réponses (message de l'OPCO gardé, tronqué à 500 caractères, secrets jamais repris) :
  - 400 / 1xxx → `OpcoFailed("L'OPCO a refusé la demande : <descriptions de errors[] jointes par « ; »>")`.
  - 401 → un seul nouvel essai avec `token(fresh: true)`, puis `OpcoFailed(configuration: true, "Accès refusé par l'OPCO : vérifiez l'identifiant et le secret du client OAuth.")`.
  - 403 → `OpcoFailed(configuration: true, "Clé CFA refusée ou expirée : renouvelez-la sur le portail de l'OPCO.")`.
  - 429, 5xx, `ConnectionException` → `OpcoRetryLater("OPCO indisponible (HTTP <n>).", Retry-After)`.
  - Réglage incomplet (URL, jeton, secrets) → `OpcoFailed(configuration: true, "Configuration OPCO incomplète : …")`.

- [ ] **Step 1: Write the failing tests** (`Http::swap((new Factory)->preventStrayRequests())`, `HostPolicy::resolveUsing(fn () => ['203.0.113.10'])`, config de test `opcoConfig()` avec secrets factices)

```php
it('sends the three mandatory headers, the CFA key and the bearer token on every call', function () {
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/status') && $r->header('EDITEUR') === ['Octopus-ERP']
        && $r->header('LOGICIEL') === ['Octopus-ERP'] && $r->header('VERSION') === [config('app.version')]
        && $r->header('X-Api-Key') === ['cle-cfa-test'] && $r->header('Authorization') === ['Bearer jeton-1']);
});
it('caches the token per organisme, encrypted, for less than sixty minutes', function () {
    expect(OpcoClient::cacheKey($c))->toStartWith('tenant:'.tenant()->id.':opco:'.$c->id.':token:')
        ->and(Cache::get(OpcoClient::cacheKey($c)))->not->toContain('jeton-1');
    Http::assertSentCount(2); // un jeton pour deux appels
});
it('retries once with a fresh token on a 401, then fails with a configuration message', function () { /* … */ });
it('reads every page of the dossier states', function () { /* total 3, count 2 puis 1 → 3 lignes, numeroPage=1 puis 2 */ });
it('sends the invoice as multipart with the JSON and the PDF', function () { /* parties « facture » et « fichier », numeroInterneFacture rendu */ });
it('translates an OPCO refusal into French and keeps the OPCO message', function () {
    // 400 de la spécification → message contient « La somme des montants des lignes »
});
it('asks to retry later on 429, 5xx and timeouts, never on 400, 401 or 403', function () { /* OpcoRetryLater vs OpcoFailed */ });
it('returns null for an unknown dossier', fn () => /* 404 */ null);
it('refuses an API URL pointing to a private or internal address', function () { /* OpcoApiUrl + HostPolicy */ });
it('never writes a secret in an error message', function () { /* client_secret absent de getMessage() même si l'OPCO le renvoie */ });
```

- [ ] **Step 2: Run** — `pest OpcoClientTest` → FAIL.
- [ ] **Step 3: Implement** `OpcoApiUrl`, `OpcoFailed`, `OpcoRetryLater`, `OpcoClient` (`Http::acceptJson()->withoutRedirecting()->withOptions(HostPolicy::pinned(...))`, hôtes vérifiés à chaque appel, pas de suivi de redirection).
- [ ] **Step 4: Run** — `pest OpcoClientTest` → PASS.
- [ ] **Step 5: Commit** — `feat: OPCO API client (OAuth, CFA key, pagination, multipart)`

---

### Task 4: Adaptateur OPCO — un connecteur par OPCO et test de connexion

**Files:**
- Create: `tms/app/Modules/Connectors/Opco/OpcoConnector.php` (abstraite, `implements Connector, HasFormLabels, HasFormFields`)
- Create: `tms/app/Modules/Connectors/Opco/Opcos/{AfdasConnector,AktoConnector,AtlasConnector,ConstructysConnector,OcapiatConnector,Opco2iConnector,CohesionSocialeConnector,OpcoEpConnector,MobilitesConnector,SanteConnector,OpcommerceConnector}.php` (chacune : `key()` et `label()` seulement)
- Modify: `tms/app/Modules/Connectors/ConnectorsServiceProvider.php` (`OpcoConnector::ALL` ajouté à `CONNECTORS`)
- Test: `tms/tests/Feature/Connectors/OpcoConnectorTest.php` ; vérifier que `tests/Feature/Connectors/ConnectorsTest.php` reste vert (liste des connecteurs).

**Interfaces:**
- Consumes: `OpcoClient` (tâche 3), `Connector` (`Connectors/Core/Connector.php:11`), `ConnectorRegistry::register` (`ConnectorRegistry.php:24`).
- Produces:
  - `abstract class OpcoConnector` : `public const ALL = [AfdasConnector::class, …]` (11) ; `abstract public static function officialKey(): string` (clé de `Funders::officialOpcos()`, ex. `opco_ep`) ; `kind()` = `ConnectorKind::Sync`.
  - `settingsRules()` : `api_url` (`required`, `OpcoApiUrl`), `token_url` (`required`, `OpcoApiUrl`), `scope` (`nullable`, `max:200`), `funder_organisation_id` (`nullable`, `uuid`), `payment_method_id` (`nullable`, `uuid`, `exists:reference_items,id` liste `payment_method`), `switch_on` (`required`, `date_format:Y-m-d`). `secretKeys()` : `['client_id', 'client_secret', 'cfa_key']`.
  - `labels()` : « Adresse de l'API », « Adresse du jeton OAuth », « Portée OAuth (vide = .default) », « Fiche financeur de l'OPCO (vide = trouvée par son nom) », « Mode de règlement des virements », « Date de bascule (échéances ouvertes avant : jamais facturées par Octopus) », « Identifiant du client OAuth », « Secret du client OAuth », « Clé CFA ».
  - `fields()` : `payment_method_id` en `select` (options : `ReferenceItem` actifs de `ReferenceList::PaymentMethod`) ; `switch_on` en `text` avec `help` « AAAA-MM-JJ ».
  - `test(ConnectorConfig $c): ConnectionTestResult` : jeton, `status()`, `cfaKeyExpiresOn($c, $siren)` (SIREN = 9 premiers chiffres du SIRET de `$c->company`, sinon de la société par défaut) ; succès « Connexion à <label> réussie. Clé CFA valable jusqu'au JJ/MM/AAAA. » ; échec = message de `OpcoFailed` / `OpcoRetryLater` ; ne lève jamais.
  - Sous-classe : `AktoConnector::key()` = `'opco_akto'`, `label()` = `'AKTO (API Convergence)'`, `officialKey()` = `'akto'` (même schéma pour les dix autres, libellés de `OfficialOpcos`).

- [ ] **Step 1: Write the failing tests**

```php
it('registers one connector per official OPCO, keys and labels following the CRM list', function () {
    $official = collect(app(Funders::class)->officialOpcos())->pluck('label', 'key');
    foreach (OpcoConnector::ALL as $class) {
        expect(app(ConnectorRegistry::class)->has($class::key()))->toBeTrue()
            ->and($official)->toHaveKey($class::officialKey())
            ->and($class::label())->toStartWith($official[$class::officialKey()]);
    }
    expect(OpcoConnector::ALL)->toHaveCount(11)->and(AktoConnector::key())->toBe('opco_akto')->and(OpcoEpConnector::key())->toBe('opco_ep');
});
it('tests the connection: token, status, then the expiry of the CFA key', function () {
    $r = app(AktoConnector::class)->test($c);
    expect($r->ok)->toBeTrue()->and($r->message)->toBe('Connexion à AKTO (API Convergence) réussie. Clé CFA valable jusqu\'au 02/01/2028.');
});
it('reports a refused CFA key without throwing nor showing a secret', function () { /* 403 → ok false, message sans 'cle-cfa-test' */ });
it('saves the settings per company and never sends the secrets back', function () {
    // PUT admin/connectors/opco_akto?company=… ; GET edit : props secrets = {client_id: true, …}, aucune valeur
});
it('refuses a switch date or an API URL that is not acceptable', function () { /* 422 */ });
```

- [ ] **Step 2: Run** — `pest OpcoConnectorTest` → FAIL.
- [ ] **Step 3: Implement** la classe de base, les 11 sous-classes, l'enregistrement.
- [ ] **Step 4: Run** — `pest OpcoConnectorTest` puis `pest ConnectorsTest` et `pest ModuleBoundariesArchTest` → PASS.
- [ ] **Step 5: Commit** — `feat: one OPCO connector per official OPCO with connection test`

---

### Task 5: Finance — brouillon d'échéance (facture de dossier au financeur)

**Files:**
- Create: `tms/database/migrations/2027_02_24_000002_add_instalment_drafts_to_invoices.php` : remplace `invoices_one_open_draft` (`2027_01_13_000001`) par `create unique index invoices_one_open_draft on invoices (dossier_id, recipient_key, kind) where status = 'draft' and draft_key is null` ; ajoute `create unique index invoices_instalment_draft_unique on invoices (dossier_id, recipient_key, draft_key) where status = 'draft' and draft_key is not null and origin = 'dossier'` ; `down()` refuse s'il existe un brouillon de dossier avec `draft_key`.
- Create: `tms/app/Modules/Finance/Public/InstalmentInvoices.php`
- Modify: `tms/app/Modules/Finance/Invoices/Invoice.php` (`public const RHYTHM_INSTALMENT = 'instalment';` ; `isInstalment(): bool` = `origin === dossier && draft_key !== null`)
- Test: `tms/tests/Feature/Finance/InstalmentInvoicesTest.php`

**Interfaces:**
- Consumes: `Billing\Dossiers::one` (`Finance/Billing/Dossiers.php:19`), `InvoiceTotals::exempt|rateFor|line|apply`, `Sessions\Public\Billing::allows|lockDossier`, mécanique de `CommitmentInvoices::draft` (`Finance/Public/CommitmentInvoices.php:53`).
- Produces (`Finance\Public\InstalmentInvoices`) :
  - `draft(?User $by, array $header, array $lines): array{id: string, url: string}` — `$header` : `dossier_id`, `funding_id`, `draft_key` (ex. `opco:<opco dossier id>:1`, ≤ 120), `period_from`, `period_to` ; `$lines` : liste de `{label, description, unit_price_cents, match_key}` (quantité `1`, unité `forfait`, kind `FREE`, TVA par `InvoiceTotals::rateFor(exempt, null, null)`). `$by` null = synchronisation (aucun contrôle de droit, `created_by` null) ; sinon `Billing::allows($by, 'finance.invoices.manage', $dossierId)` ou 403. Sous `Billing::lockDossier`. Refus : financement inconnu du dossier, financement non `agreed`, sans `agreement_number` (`InvoiceValidator::NO_AGREEMENT`) ; brouillon déjà ouvert pour la clé → `ValidationException` `draft_key` « Un brouillon est déjà ouvert pour cette échéance. ». Destinataire = financeur du financement (`recipient_type`/`recipient_id`), société = celle du dossier, `rhythm` = `basis` = `instalment`, `cut_off` null.
  - `static invoiced(array $fundingIds): array<string, array<string, array{invoice_id: string, status: string, number: ?string, net_ht_cents: int, total_ttc_cents: int}>>` — financement → `draft_key` → dernière pièce (brouillon compris, `status` `draft|validated|sent`), net = HT de la facture − avoirs validés qui la corrigent ; une requête (plus une pour les avoirs).

- [ ] **Step 1: Write the failing tests** (support : `fiSeed()` de `tests/Feature/Finance/Support/invoices.php`, financement OPCO `agreed` avec numéro d'accord)

```php
it('drafts an instalment invoice to the funder on the dossier, one free line per share', function () {
    $r = app(InstalmentInvoices::class)->draft(fiManager(), ['dossier_id' => $d, 'funding_id' => $f, 'draft_key' => 'opco:x:1', 'period_from' => '2027-01-01', 'period_to' => '2027-06-30'],
        [['label' => 'Pédagogie', 'description' => 'Dossier OPCO 2027-APP-1, échéance 1', 'unit_price_cents' => 250000, 'match_key' => 'opco:PEDAGOGIE']]);
    $i = Invoice::query()->findOrFail($r['id']);
    expect($i->origin)->toBe('dossier')->and($i->funding_id)->toBe($f)->and($i->draft_key)->toBe('opco:x:1')
        ->and($i->total_ht_cents)->toBe(250000)->and($i->rhythm)->toBe('instalment');
});
it('keeps one open draft per instalment, two instalments at once', function () { /* clés :1 et :2 → deux brouillons ; :1 encore → ValidationException */ });
it('refuses a funding not agreed or without agreement number', function () { /* … */ });
it('forbids a user without finance.invoices.manage on the dossier', function () { /* 403 */ });
it('drafts without author for the synchronisation', function () { /* $by null → created_by null */ });
it('tells what each instalment key of a funding has invoiced, credit notes deducted', function () { /* invoiced() après validation + avoir partiel */ });
```

- [ ] **Step 2: Run** — `pest InstalmentInvoicesTest` → FAIL.
- [ ] **Step 3: Migration + service.**
- [ ] **Step 4: Run** — `pest InstalmentInvoicesTest` puis `pest InvoiceDraftsTest` → PASS (l'index ordinaire garde son effet pour `draft_key` nul).
- [ ] **Step 5: Commit** — `feat: instalment drafts of a dossier funding (Finance public service)`

---

### Task 6: Finance — validation d'une facture d'échéance, contrôle et registre « après validation »

**Files:**
- Create: `tms/app/Modules/Finance/Public/InstalmentDueCheck.php` (calque `CommitmentDueCheck`, `Finance/Public/CommitmentDueCheck.php:14`)
- Create: `tms/app/Modules/Finance/Public/ValidatedInvoices.php`
- Modify: `tms/app/Modules/Finance/Invoices/InvoiceValidator.php` (`validate()` : après `plans->lock`, `InstalmentDueCheck::run($invoice)` si `isInstalment()` et facture ; `check()` : pour `isInstalment()`, remplacer `InvoiceDrafts::recipientOf` (qui écarte un financement `external_billing`, `InvoiceDrafts.php:440`) par : financement présent sur le dossier, `agreed`, `agreement_number` non vide, destinataire = son financeur ; fin de transaction : `DB::afterCommit(fn () => ValidatedInvoices::dispatch($invoice))`)
- Modify: `tms/app/Modules/Finance/Public/InstalmentInvoices.php` (`frozen`, `archive`)
- Test: `tms/tests/Feature/Finance/InstalmentValidationTest.php`

**Interfaces:**
- Produces:
  - `InstalmentDueCheck::register(string $name, Closure(array{id: string, dossier_id: string, funding_id: string, draft_key: string, total_ttc_cents: int, lines: list<array{match_key: ?string, total_ht_cents: int}>}): void $check): void` ; `run(Invoice $draft): void` ; `flush()`. Le module lève une `UserFacingHttpException(409, …)` pour refuser.
  - `ValidatedInvoices::register(string $name, Closure(array{id: string, kind: string, dossier_id: ?string, funding_id: ?string, draft_key: ?string, corrected_invoice_id: ?string}): void $listener): void` ; `dispatch(Invoice $piece): void` (appelé après commit, une exception d'un module est journalisée par `report()` sans annuler la validation) ; `flush()`.
  - `InstalmentInvoices::frozen(string $invoiceId): ?array{id: string, number: string, issued_on: string, total_ttc_cents: int, company_id: string, recipient_id: string, funding_id: string, dossier_id: string, draft_key: string, lines: list<array{label: string, total_ht_cents: int, match_key: ?string}>}` (validée/envoyée et `isInstalment()` seulement) ; `archive(string $invoiceId): ?array{bytes: string, file_name: string}` (archive `InvoicePdf::archived` dont le sha256 = `pdf_sha256`, sinon null ; jamais re-rendue).

- [ ] **Step 1: Write the failing tests**

```php
it('validates an instalment invoice to a funding billed elsewhere', function () {
    InvoicedElsewhere::register('test', fn (array $ids) => in_array($f, $ids, true) ? [$f => 'Facturé par échéances OPCO'] : []);
    expect(fiValidate($draft)->status)->toBe(InvoiceStatus::Validated);
});
it('lets the module refuse the validation of an instalment invoice', function () {
    InstalmentDueCheck::register('test', fn () => throw new UserFacingHttpException(409, 'Échéance déjà facturée.'));
    expect(fn () => fiValidate($draft))->toThrow(UserFacingHttpException::class, 'Échéance déjà facturée.');
    expect(Invoice::query()->find($draft->id)->number)->toBeNull();
});
it('tells the modules once the validation is committed, never on a rollback', function () { /* listener appelé avec draft_key ; Gotenberg en échec → jamais appelé */ });
it('serves the frozen invoice and its verified archive only', function () { /* archive altérée → null */ });
it('still refuses an ordinary invoice to a funding billed elsewhere', function () { /* draft_key null → NOT_INVOICEABLE inchangé */ });
```

- [ ] **Step 2: Run** — `pest InstalmentValidationTest` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** — `pest InstalmentValidationTest`, `pest InvoiceValidationTest`, `pest InvoiceIntegrityTest`, `pest CommitmentInvoicesTest` → PASS.
- [ ] **Step 5: Commit** — `feat: validate instalment invoices and announce validated pieces`

---

### Task 7: Finance — règlement enregistré par une synchronisation (sans auteur)

**Files:**
- Create: `tms/app/Modules/Finance/Public/AutomaticPayments.php`
- Modify: `tms/app/Modules/Finance/Payments/Payments.php` (`record(?User $by, array $data, ?string $source = null)` ; `writeAllocations(…, ?User $by)` ; audit `payment.recorded` avec `'source' => $source` dans les nouvelles valeurs ; `created_by` / `updated_by` null quand `$by` est null — colonnes déjà nullables)
- Test: `tms/tests/Feature/Finance/AutomaticPaymentsTest.php`

**Interfaces:**
- Produces: `AutomaticPayments::record(array $data, string $source): array{id: string, created: bool, allocated_cents: int}` — `$data` : `payer_organisation_id`, `company_id`, `received_on` (Y-m-d), `amount_cents`, `method_id`, `reference` (≤ 100), `allocations` : `list<array{invoice_id: string, amount_cents: int}>`. Un règlement existant du même payeur, de la même société et de la même `reference` → rendu tel quel (`created` false), rien d'écrit. Chaque affectation est plafonnée au reste dû de la facture (`Balances::of`) ; le reste du montant demeure non affecté. Montants passés à `Payments::record` par `Money::input`.

- [ ] **Step 1: Write the failing tests**

```php
it('records one transfer settling several invoices, without author', function () {
    $r = app(AutomaticPayments::class)->record(['payer_organisation_id' => $opco, 'company_id' => $co, 'received_on' => '2027-03-10', 'amount_cents' => 650000,
        'method_id' => $virement, 'reference' => 'VIR-2024124578', 'allocations' => [['invoice_id' => $a, 'amount_cents' => 300000], ['invoice_id' => $b, 'amount_cents' => 350000]]], 'Synchronisation OPCO');
    $p = Payment::query()->findOrFail($r['id']);
    expect($p->created_by)->toBeNull()->and($p->allocations()->sum('amount_cents'))->toBe(650000);
    expect(AuditLog::query()->where('event', 'payment.recorded')->latest()->first()->new_values['source'])->toBe('Synchronisation OPCO');
});
it('never records the same transfer twice (a payment typed by hand first)', function () { /* même référence → created false */ });
it('caps an allocation at what is left of the invoice', function () { /* reste dû 1000 → affecté 1000, allocated_cents */ });
```

- [ ] **Step 2: Run** — `pest AutomaticPaymentsTest` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** — `pest AutomaticPaymentsTest` puis `pest PaymentsTest` → PASS.
- [ ] **Step 5: Commit** — `feat: payments recorded by a synchronisation`

---

### Task 8: Sessions — service public de mise à jour d'un financement

**Files:**
- Create: `tms/app/Modules/Sessions/Public/FundingUpdates.php`
- Test: `tms/tests/Feature/Sessions/FundingUpdatesTest.php`

**Interfaces:**
- Consumes: `FundingWriter::update` et `FundingWriter::input` (`Sessions/Fundings/FundingWriter.php:76,117`), qui prennent le verrou du dossier et appliquent `BillingGuards::fundingLocked` / `funderLocked`.
- Produces: `FundingUpdates::apply(string $fundingId, array $changes): void` — `$changes` ⊂ `{agreement_number: string, amount_cents: int, agreed: true, pays_directly: true}` ; `agreed` → `status = agreed` et `agreed_on` = aujourd'hui (Paris) s'il était vide ; `amount_cents` → `Amounts::decimal` ; lève la `ValidationException` de `FundingWriter` telle quelle ; journalise par l'`Auditable` du modèle. `FundingUpdates::of(array $fundingIds): array<string, array{dossier_id: string, funder_organisation_id: ?string, status: string, amount_cents: int, agreement_number: ?string, pays_directly: bool}>` (une requête).

- [ ] **Step 1: Write the failing tests**

```php
it('records the OPCO agreement on a funding under the dossier lock', function () {
    FundingUpdates::apply($f->id, ['agreement_number' => '2027-APP-1', 'amount_cents' => 650000, 'agreed' => true, 'pays_directly' => true]);
    expect($f->fresh())->status->toBe(FundingStatus::Agreed)->agreement_number->toBe('2027-APP-1')->amount->toBe('6500.00')->pays_directly->toBeTrue();
});
it('keeps the other columns and refuses what the invoicing locked', function () { /* BillingGuards FUNDING_LOCKED → ValidationException pays_directly */ });
it('refuses a cancelled dossier', function () { /* 409 */ });
```

- [ ] **Step 2: Run** — `pest FundingUpdatesTest` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** — `pest FundingUpdatesTest` → PASS.
- [ ] **Step 5: Commit** — `feat: public service updating a dossier funding`

---

### Task 9: Module Opco — tables, modèles, fournisseur de service, frontières

**Files:**
- Create: `tms/database/migrations/2027_02_24_000003_create_opco_tables.php` (sans FK vers les tables d'autres modules, comme `commitment_id`) :
  - `opco_connections` : `id`, `tenant_id`, `connector_config_id` uuid unique, `dossiers_synced_on` date null, `invoices_synced_on` date null, `cfa_key_expires_on` date null, `last_error` text null, `last_error_at` timestampTz null, timestamps.
  - `opco_dossiers` : `id`, `tenant_id`, `connector_key` string(40), `connector_config_id` uuid, `funding_id` uuid **null** (unique partiel `where funding_id is not null`), `dossier_id` uuid null (index), `numero_interne` string(50), `numero_externe` string(50) null, `numero_deca` string(50) null, `etat` string(30), `engagement_cents` bigint null, `annex_fees` jsonb null (`[{nature, total_cents}]` de `engagementsFraisAnnexe`, lus et affichés, jamais facturés au lot 1), `linked_by` string(10) null (`auto|manual`, CHECK), `synced_at` timestampTz null, `last_error` text null, timestamps ; unique (`connector_config_id`, `numero_interne`).
  - `opco_instalments` : `id`, `tenant_id`, `opco_dossier_id` (FK, cascade), `numero` int, `codification` string(50) default '', `opens_on`, `starts_on`, `ends_on` date null, `siret_cfa` char(14) null, `total_cents`, `pedagogy_cents`, `rqth_cents`, `paid_cents`, `pending_cents` bigint, `portal_billed_at` timestampTz null, `auto_drafted_at` timestampTz null, timestamps ; unique (`opco_dossier_id`, `numero`).
  - `opco_invoice_transmissions` : `id`, `tenant_id`, `invoice_id` uuid unique, `opco_dossier_id` (FK), `instalment_numero` int, `status` string(10) (`pending|sent|failed`, CHECK), `numero_interne_facture` string(50) null, `etat` string(30) null, `reference_virement` string(100) null, `paid_on` date null, `paid_cents` bigint null, `payment_id` uuid null, `opco_comment` text null, `error` text null, `connector_run_id` uuid null, timestamps.
  - `Rls::enable` sur les quatre.
- Create: `tms/app/Modules/Opco/Models/{OpcoConnection,OpcoDossier,OpcoInstalment,OpcoInvoiceTransmission}.php` (`BelongsToTenant`, `HasUuids`, `Auditable` sur `OpcoDossier` et `OpcoInvoiceTransmission` ; casts centimes `integer`)
- Create: `tms/app/Modules/Opco/OpcoServiceProvider.php`, `tms/app/Modules/Opco/OpcoRights.php`, `tms/app/Modules/Opco/OpcoConfigs.php`, `tms/app/Modules/Opco/CLAUDE.md`
- Modify: `tms/bootstrap/providers.php` (`OpcoServiceProvider` après `MarchesServiceProvider`)
- Modify: `tms/tests/Arch/ModuleBoundariesArchTest.php` (`OPCO_TABLES`, « aucun module n'importe Opco », `OPCO_FOREIGN_REFERENCE` : `Sessions\Public`, `Finance\Public`, `Crm\Public`, `Connectors\Core\(ConnectorConfig|ConnectorRun|ConnectorRegistry)`, `Connectors\Opco\*` ; et son test « detects every way ») ; `Connectors\Opco` : aucun `App\Modules\` hors `Core\` et `Connectors\`.
- Test: `tms/tests/Feature/Opco/OpcoSchemaTest.php`

**Interfaces:**
- Produces:
  - `OpcoRights` : `DOSSIERS_VIEW = 'sessions.dossiers.view'`, `DOSSIERS_UPDATE = 'sessions.dossiers.update'`, `INVOICES_VIEW = 'finance.invoices.view'`, `INVOICES_MANAGE = 'finance.invoices.manage'`.
  - `OpcoConfigs::active(): list<ConnectorConfig>` (clés `OpcoConnector::ALL`, `enabled`) ; `OpcoConfigs::for(string $connectorKey, ?string $companyId): ?ConnectorConfig` (celle de la société, sinon celle de tout l'organisme) ; `OpcoConfigs::funderOf(ConnectorConfig $c): ?string` (réglage `funder_organisation_id` s'il est un financeur, sinon `Funders::existing(label officiel, null, officialKey)`) ; `OpcoConfigs::byFunder(string $organisationId, ?string $companyId): ?ConnectorConfig` ; `OpcoConfigs::connection(ConnectorConfig $c): OpcoConnection` (créée au besoin).
  - `OpcoServiceProvider::register()` : `MorphAliases::register(['opco_dossier' => OpcoDossier::class, 'opco_invoice_transmission' => OpcoInvoiceTransmission::class])` ; `boot()` vide à ce stade : les registres viennent des tâches 10 à 16 ; les routes passent par `tms/routes/opco.php`, inclus dans `routes/web.php` comme `marches.php` (tâche 10).

- [ ] **Step 1: Write the failing tests**

```php
it('creates the OPCO tables with tenant, RLS and the uniqueness rules', function () {
    foreach (['opco_connections', 'opco_dossiers', 'opco_instalments', 'opco_invoice_transmissions'] as $t) { expect(rlsEnabled($t))->toBeTrue(); }
    // deux opco_dossiers sur le même funding_id → UniqueConstraintViolationException ; deux à funding_id null → acceptés
});
it('finds the configuration of an OPCO for a company, then for the whole organisme', function () { /* OpcoConfigs::for */ });
it('finds the funder fiche of an OPCO by its official name when none is set', function () { /* Funders::ensure('AKTO','opco','akto') puis funderOf */ });
```

- [ ] **Step 2: Run** — `pest OpcoSchemaTest` → FAIL.
- [ ] **Step 3: Implement** migration, modèles, `OpcoConfigs`, fournisseur, `CLAUDE.md` du module (frontières, registres, pas de donnée personnelle, montants, appels synchrones autorisés).
- [ ] **Step 4: Run** — `pest OpcoSchemaTest`, `pest ModuleBoundariesArchTest`, `pest tests/Arch` → PASS.
- [ ] **Step 5: Dictionnaire** — `tms/docs/data-dictionary.md` : les quatre tables.
- [ ] **Step 6: Commit** — `feat: Opco module tables and boundaries`

---

### Task 10: Appairage automatique et manuel, « facturé ailleurs », garde du financeur

**Files:**
- Create: `tms/app/Modules/Opco/Linking/OpcoMatcher.php` (pur)
- Create: `tms/app/Modules/Opco/Linking/OpcoCandidates.php`
- Create: `tms/app/Modules/Opco/Linking/OpcoLinker.php`
- Create: `tms/app/Modules/Opco/Http/OpcoLinkController.php`, `tms/routes/opco.php` ; Modify `tms/routes/web.php`
- Modify: `tms/app/Modules/Opco/OpcoServiceProvider.php` (`InvoicedElsewhere::register('opco', …)`, `BillingGuards::register(BillingGuards::FUNDER_LOCKED, 'opco', …)`)
- Test: `tms/tests/Unit/Opco/OpcoMatcherTest.php`, `tms/tests/Feature/Opco/OpcoLinkingTest.php`, support `tms/tests/Feature/Opco/Support/opco.php` (`opSetUp()`, `opConfig()`, `opContract()` déclarant `Paperwork::registerAlternance` et `registerAlternanceMany`, `opFakeApi(array $dossiers)` sur `Http::fake`)

**Interfaces:**
- Consumes: `OpcoClient::dossier` (tâche 3), `FundingUpdates::apply|of` (tâche 8), `Billing::fundingsOfFunder` (`Sessions/Public/Billing.php:496`), `Paperwork::alternanceMany` (`Sessions/Public/Paperwork.php:85`, clés `apprentice_person_id`, `employer_organisation_id`, `starts_on`, `opco_organisation_id`), `Fiches::contactCard` (`first_name`, `last_name`, `birth_date`), `Fiches::organisationCodes` (`siret`), `Funders::comparable` (`Crm/Public/Funders.php:157`), `CommitmentInvoices::dossierBilled` (`Finance/Public/CommitmentInvoices.php:190`).
- Produces:
  - `OpcoMatcher::match(array $opco, list<array> $candidates): ?string` — `$opco` = `{last_name, usage_name, first_name, birth_date, employer_siret, starts_on}`, candidat = `{funding_id, last_name, first_name, birth_date, employer_siret, starts_on}` ; rend le `funding_id` **seulement si exactement un** candidat correspond.
  - `OpcoCandidates::unlinked(ConnectorConfig $c): list<array{funding_id: string, dossier_id: string, last_name: ?string, first_name: ?string, birth_date: ?string, employer_siret: ?string, starts_on: ?string}>` — financements du financeur de l'OPCO (`OpcoConfigs::funderOf`), non `refused`, non reliés, dont le dossier a un contrat d'alternance et appartient à la société de la configuration (si elle en a une). Données personnelles en mémoire seulement.
  - `OpcoLinker::autoLink(ConnectorConfig $c, OpcoDossier $api /* DTO tâche 2 */): ?Models\OpcoDossier` (null : laissé « à relier ») ; `previewManual(User $by, string $fundingId, string $numeroExterne, string $numeroDeca): array{numero_externe: string, etat_label: string, apprentice: string, employer: string, starts_on: ?string, ends_on: ?string, matches: bool}` (appel synchrone `PREVIEW_TIMEOUT_SECONDS`, rien d'écrit) ; `linkManual(User $by, string $fundingId, string $numeroExterne, string $numeroDeca): Models\OpcoDossier` ; `unlink(User $by, Models\OpcoDossier $d): void`.
  - Relier = dans une transaction : refus si `CommitmentInvoices::dossierBilled([$fundingId])` non vide (« Ce financement a déjà une facture : faites un avoir avant de le relier à l'OPCO. ») ; écrire `opco_dossiers` (`funding_id`, `dossier_id`, numéros, `etat`, `engagement_cents`, `linked_by`) ; `FundingUpdates::apply($fundingId, ['agreement_number' => numeroExterne, 'pays_directly' => true] + (etat = ENGAGE ? ['agreed' => true, 'amount_cents' => engagement] : []))`.
  - Délier : refusé dès qu'une transmission existe (« Une facture a déjà été transmise à l'OPCO pour ce dossier : impossible de le délier. ») ; remet `funding_id` et `dossier_id` à null (le financement garde son numéro).
  - `OpcoFundings::invoicedElsewhere(list<string> $fundingIds): array<string, string>` → « Facturé par échéances OPCO (dossier n° <numero_externe>) » ; garde `FUNDER_LOCKED` : « Ce financement est relié au dossier OPCO n° … : déliez-le avant de changer son financeur. ».
  - Routes (`auth`) : `POST opco/fundings/{funding}/preview` (JSON, `throttle:connector-test`), `POST opco/fundings/{funding}/link`, `DELETE opco/dossiers/{opcoDossier}/link` ; droit `OpcoRights::DOSSIERS_UPDATE` sur le dossier du financement par `Paperwork::allows`, 404 hors périmètre de consultation (`Route::bind`).

- [ ] **Step 1: Write the failing tests**

```php
// OpcoMatcherTest (algorithme)
it('links exactly one candidate on name, first name, birth date, employer SIRET and start date', fn () => expect(OpcoMatcher::match($opco, [$a, $b]))->toBe($a['funding_id']));
it('accepts the usage name and ignores accents, case and punctuation', fn () => /* « Lefèvre-Martin » = « LEFEVRE MARTIN » */ null);
it('links nothing on zero or several candidates', fn () => expect(OpcoMatcher::match($opco, []))->toBeNull()->and(OpcoMatcher::match($opco, [$a, $aBis]))->toBeNull());

// OpcoLinkingTest
it('links automatically a dossier filed by the employer and records the agreement', function () { /* ENGAGE → funding agreed, amount 6500.00, agreement_number = numeroExterne, pays_directly */ });
it('previews without linking and stores nothing personal', function () {
    $p = $this->actingAs($user)->postJson("/opco/fundings/{$f}/preview", ['numero_externe' => '2027-APP-1', 'numero_deca' => '0102'])->assertOk()->json();
    expect($p['apprentice'])->toBe('Léa Martin')->and(OpcoDossier::query()->count())->toBe(0);
    // 404 API → 422 « Dossier OPCO introuvable : vérifiez le numéro et le numéro DECA. » ; panne → 503 message français
});
it('refuses to link a funding already invoiced on the dossier', function () { /* message exact du § 5.4 */ });
it('takes the linked funding out of the ordinary billing', function () { /* fiDue : pas de ligne funding:<id> */ });
it('unlinks until an invoice is transmitted', function () { /* … puis refus */ });
it('keeps the funder of a linked funding', function () { /* FundingWriter::update funder → ValidationException */ });
it('forbids linking outside the dossier scope', function () { /* 404 / 403 */ });
```

- [ ] **Step 2: Run** — `pest OpcoMatcherTest` puis `pest OpcoLinkingTest` → FAIL.
- [ ] **Step 3: Implement `OpcoMatcher::match`** :

```php
$key = fn (?string $s) => Funders::comparable((string) $s);
$names = array_filter([$key($opco['last_name']), $key($opco['usage_name'])]);
$hits = array_values(array_filter($candidates, fn (array $c) =>
    in_array($key($c['last_name']), $names, true)
    && $key($c['first_name']) === $key($opco['first_name'])
    && $c['birth_date'] !== null && $c['birth_date'] === $opco['birth_date']
    && $c['employer_siret'] !== null && preg_replace('/\D/', '', $c['employer_siret']) === preg_replace('/\D/', '', (string) $opco['employer_siret'])
    && $c['starts_on'] !== null && $c['starts_on'] === $opco['starts_on']));
return count($hits) === 1 ? $hits[0]['funding_id'] : null;
```

- [ ] **Step 4: Implement** `OpcoCandidates`, `OpcoLinker`, `OpcoFundings`, contrôleur, routes, registrations.
- [ ] **Step 5: Run** — `pest OpcoMatcherTest`, `pest OpcoLinkingTest`, `pest InvoicedElsewhereTest` → PASS.
- [ ] **Step 6: Commit** — `feat: link apprenticeship fundings to their OPCO dossier`

---

### Task 11: Synchronisation planifiée `tms:opco:sync` (dossiers, échéances, clé CFA)

**Files:**
- Create: `tms/app/Modules/Opco/Sync/OpcoSync.php`
- Create: `tms/app/Modules/Opco/Sync/SyncOpcoConnection.php` (job `ShouldQueue`, `TenantAwareJob`, `$tries = 5`, `backoff()` = `[60, 300, 900, 3600]`, `ShouldBeUnique` par `connector_config_id`)
- Create: `tms/app/Modules/Opco/Sync/SyncOpcoDossier.php` (job « Actualiser » d'un dossier relié)
- Create: `tms/app/Console/Commands/OpcoSyncCommand.php` (`tms:opco:sync`)
- Modify: `tms/routes/console.php` (`Schedule::command('tms:opco:sync')->hourly()->between('7:00', '20:00')->timezone('Europe/Paris')->withoutOverlapping()->onOneServer();`)
- Test: `tms/tests/Feature/Opco/OpcoSyncTest.php`

**Interfaces:**
- Consumes: `OpcoClient::dossierStates|dossier|cfaKeyExpiresOn` (tâche 3), `OpcoLinker::autoLink` (tâche 10), `FundingUpdates::apply`, `InstalmentInvoices::invoiced` (tâche 5), `ConnectorRun::track` (`Connectors/Core/ConnectorRun.php:48`), `ForEachTenant::run`.
- Produces:
  - `OpcoSync::run(ConnectorConfig $c): string` (résumé sans donnée personnelle, ex. « 12 dossiers lus, 2 reliés, 1 à relier ») : (1) `dossierStates(since: dossiers_synced_on − 1 jour)` ; (2) dossier connu → `refresh()` ; inconnu et état ∉ {ANNULE, REFUSE, SOLDE} → `dossier()` puis `autoLink` ; non relié → ligne `opco_dossiers` à `funding_id` null (numéros et état seulement) ; (3) `cfa_key_expires_on` ; (4) `dossiers_synced_on` = aujourd'hui (Paris) ; erreur de configuration → `last_error` + `last_error_at`, aucune relance.
  - `OpcoSync::refresh(ConnectorConfig $c, Models\OpcoDossier $d, ?OpcoDossier $api = null): void` : met à jour `etat`, `engagement_cents`, `annex_fees`, `synced_at` ; si relié et `ENGAGE` → `FundingUpdates::apply(agreed, amount_cents)` (une `ValidationException` d'une garde devient `last_error`, jamais une exception) ; **réécrit les échéances** par upsert sur (`opco_dossier_id`, `numero`) en gardant `portal_billed_at` et `auto_drafted_at`, supprime les numéros disparus **sauf** ceux déjà facturés.
  - `SyncOpcoConnection::dispatch(string $connectorConfigId)` ; `SyncOpcoDossier::dispatch(string $opcoDossierId)` ; `OpcoRetryLater` → `release($e->retryAfter ?? backoff)`, `OpcoFailed` → `fail()` sans relance.
  - Les étapes « factures » (tâche 14) et « brouillons automatiques » (tâche 12) s'insèrent dans `OpcoSync::run` après (2).

- [ ] **Step 1: Write the failing tests**

```php
it('reads the dossiers modified since the last run and keeps them up to date', function () { /* dateModification = veille du dernier passage ; etat, engagement, échéances écrites */ });
it('keeps an unknown dossier to link, numbers and state only', function () { /* opco_dossiers.funding_id null ; aucune colonne avec le nom de l'apprenti */ });
it('rewrites the instalments from the OPCO but keeps what the user marked', function () { /* portal_billed_at conservé */ });
it('journals each run without personal data', function () { expect(ConnectorRun::query()->latest()->first()->summary)->not->toContain('Martin'); });
it('stops retrying on a configuration error and records it', function () { /* 403 → last_error « Clé CFA refusée… », job failed */ });
it('releases the job on 429 or 5xx', function () { /* release() appelé */ });
it('runs for every tenant with an enabled OPCO configuration', function () { /* artisan tms:opco:sync → Queue::assertPushed SyncOpcoConnection ×n */ });
it('records the expiry date of the CFA key', function () { /* cfa_key_expires_on = 2028-01-02 */ });
```

- [ ] **Step 2: Run** — `pest OpcoSyncTest` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** — `pest OpcoSyncTest` → PASS.
- [ ] **Step 5: Commit** — `feat: hourly OPCO synchronisation of dossiers and instalments`

---

### Task 12: Facturer une échéance — état, date de bascule, « hors Octopus », brouillon, contrôle à la validation

**Files:**
- Create: `tms/app/Modules/Opco/Billing/InstalmentStatus.php` (pur)
- Create: `tms/app/Modules/Opco/Billing/OpcoInstalmentBilling.php`
- Modify: `tms/app/Modules/Opco/Sync/OpcoSync.php` (après l'écriture des échéances : `OpcoInstalmentBilling::autoDraft` pour chaque échéance `open` sans `auto_drafted_at`)
- Modify: `tms/app/Modules/Opco/OpcoServiceProvider.php` (`InstalmentDueCheck::register('opco', fn (array $draft) => OpcoInstalmentBilling::check($draft))`)
- Modify: `tms/routes/opco.php` (`POST opco/instalments/{instalment}/draft`, `POST opco/instalments/{instalment}/portal`, `DELETE opco/instalments/{instalment}/portal`)
- Test: `tms/tests/Unit/Opco/InstalmentStatusTest.php`, `tms/tests/Feature/Opco/InstalmentBillingTest.php`

**Interfaces:**
- Consumes: `InstalmentInvoices::draft|invoiced` (tâche 5), `InstalmentDueCheck` (tâche 6), `CompanyEstablishments::issuer` (tâche 1), `OpcoConfigs` (tâche 9).
- Produces:
  - `InstalmentStatus` constantes : `UPCOMING`, `BEFORE_SWITCH`, `OUTSIDE`, `PORTAL`, `OPEN`, `DRAFTED`, `INVOICED`, `TRANSMITTED`, `PAID` ; `labels()` : À venir, Facturée hors Octopus (bascule), Facturée hors Octopus, Facturée sur le portail, Ouverte, Brouillon, Facturée, Transmise, Réglée.
  - `InstalmentStatus::of(array $i, string $switchOn, string $today, ?array $invoice, ?array $transmission): string` — `$i` = ligne `opco_instalments`, `$invoice` = entrée de `InstalmentInvoices::invoiced` pour `draft_key`, `$transmission` = `{status, etat}`.
  - `OpcoInstalmentBilling::draftKey(Models\OpcoInstalment $i): string` = `'opco:'.$i->opco_dossier_id.':'.$i->numero` ; `lines(Models\OpcoDossier $d, Models\OpcoInstalment $i, array $issuer): list<array>` ; `draft(?User $by, Models\OpcoInstalment $i): array{id: string, url: string}` ; `autoDraft(Models\OpcoInstalment $i): void` (pose `auto_drafted_at`, ne recrée jamais un brouillon supprimé) ; `markPortal(User $by, Models\OpcoInstalment $i, bool $on): void` (refusé si une facture Octopus existe) ; `check(array $draft): void`.
  - Lignes : « Pédagogie » = `total_cents − rqth_cents` (`match_key` `opco:PEDAGOGIE`), et si `rqth_cents` > 0 « Majoration RQTH » (`match_key` `opco:MAJORATION_RQTH`) ; `description` de la première ligne : « Dossier OPCO <numero_externe> (DECA <numero_deca>), échéance <numero> du JJ/MM/AAAA au JJ/MM/AAAA — Établissement <label>, SIRET <siret> » ; période = `starts_on` / `ends_on`.
  - Refus du brouillon (`ValidationException` `instalment`) : échéance pas `OPEN` ; SIRET inconnu → « SIRET <n> inconnu : ajoutez l'établissement dans Administration › Sociétés » ; TTC calculé ≠ `total_cents` → « La TVA de l'organisme changerait le montant donné par l'OPCO : vérifiez le régime de TVA de la société. ».
  - `check()` (à la validation, 409) : l'échéance existe encore et n'a pas d'autre facture validée nette > 0 ; lignes = montants actuels de l'OPCO (« Le montant de l'échéance a changé à l'OPCO : supprimez ce brouillon et recréez-le. ») ; SIRET toujours connu.

- [ ] **Step 1: Write the failing tests**

```php
// InstalmentStatusTest
it('never proposes an instalment opened before the switch date', fn () => expect(InstalmentStatus::of(inst(opens: '2026-12-01'), '2027-01-01', '2027-02-01', null, null))->toBe(InstalmentStatus::BEFORE_SWITCH));
it('reads an instalment paid or in instruction at the OPCO as billed outside Octopus', fn () => /* paid_cents > 0 → OUTSIDE */ null);
it('keeps our transmitted instalment out of the outside-billed state', fn () =>
    expect(InstalmentStatus::of(inst(pending: 250000), '2027-01-01', '2027-02-01', ['status' => 'validated', 'net_ht_cents' => 250000], ['status' => 'sent', 'etat' => 'TRANSMIS']))->toBe(InstalmentStatus::TRANSMITTED));
// InstalmentBillingTest
it('drafts the opened instalment with the OPCO amounts and the issuing establishment', function () { /* lignes, description, recipient = OPCO */ });
it('bills the total minus the RQTH as pedagogy when the pedagogy share is zero', function () { /* total 100050, rqth 0, pédagogie 0 → ligne 100050 */ });
it('drafts an instalment whose codification is empty', function () { /* draft_key opco:<id>:1 */ });
it('blocks the draft of an unknown SIRET with the French message', function () { /* … */ });
it('creates the draft once by the synchronisation, never again after a deletion', function () { /* auto_drafted_at */ });
it('refuses at validation an instalment whose amount changed at the OPCO', function () { /* 409 */ });
it('lets the user mark an instalment billed on the portal', function () { /* PORTAL ; refus si facture Octopus */ });
```

- [ ] **Step 2: Run** — `pest InstalmentStatusTest`, `pest InstalmentBillingTest` → FAIL.
- [ ] **Step 3: Implement `InstalmentStatus::of`** (ordre de priorité, non évident) :

```php
if ($transmission !== null && $transmission['etat'] === 'REGLE') return self::PAID;
if ($transmission !== null && $transmission['status'] === 'sent') return self::TRANSMITTED;
if ($invoice !== null && $invoice['status'] !== 'draft' && $invoice['net_ht_cents'] > 0) return self::INVOICED;
if ($invoice !== null && $invoice['status'] === 'draft') return self::DRAFTED;
if ($i['portal_billed_at'] !== null) return self::PORTAL;
if ($i['opens_on'] !== null && $i['opens_on'] < $switchOn) return self::BEFORE_SWITCH;
if ($i['paid_cents'] > 0 || $i['pending_cents'] > 0) return self::OUTSIDE;
return $i['opens_on'] !== null && $i['opens_on'] <= $today ? self::OPEN : self::UPCOMING;
```

- [ ] **Step 4: Implement** `OpcoInstalmentBilling`, routes (droit `OpcoRights::INVOICES_MANAGE` via `InstalmentInvoices::draft`), registre.
- [ ] **Step 5: Run** — les deux filtres → PASS.
- [ ] **Step 6: Commit** — `feat: bill each opened OPCO instalment as a dossier invoice`

---

### Task 13: Transmission d'une facture validée à l'OPCO

**Files:**
- Create: `tms/app/Modules/Opco/Transmission/OpcoTransmissions.php`
- Create: `tms/app/Modules/Opco/Transmission/TransmitOpcoInvoice.php` (job `TenantAwareJob`, `$tries = 5`, backoff exponentiel, réessai sur `OpcoRetryLater` seulement)
- Modify: `tms/app/Modules/Opco/OpcoServiceProvider.php` (`ValidatedInvoices::register('opco', fn (array $p) => OpcoTransmissions::onValidated($p))`)
- Modify: `tms/routes/opco.php` (`POST opco/transmissions/{transmission}/retry`, droit `OpcoRights::INVOICES_MANAGE` sur le dossier)
- Test: `tms/tests/Feature/Opco/TransmissionTest.php`

**Interfaces:**
- Consumes: `ValidatedInvoices` et `InstalmentInvoices::frozen|archive` (tâche 6), `OpcoClient::sendInvoice` (tâche 3), `Core\Companies\Company::iban` (Core est permis à tout module), `ConnectorRun::track`.
- Produces:
  - `OpcoTransmissions::onValidated(array $piece): void` — facture dont `draft_key` commence par `opco:` → ligne `opco_invoice_transmissions` (`pending`) **unique par `invoice_id`** puis `TransmitOpcoInvoice::dispatch($id)` ; un **avoir** dont la facture corrigée a une transmission → rien n'est envoyé, `opco_comment` reçoit « Avoir <n> émis : régularisez sur le portail de l'OPCO. » (alerte, tâche 15).
  - `OpcoTransmissions::payload(Models\OpcoInvoiceTransmission $t): InvoicePayload` : `numero` = numéro de facture, `dateEmission` = `issued_on` 00:00 Paris ISO 8601, `montantTotal` = TTC, `siretEmetteur` = `siret_cfa` de l'échéance, `ibanEmetteur` = IBAN de la société (absent → `OpcoFailed` « Indiquez l'IBAN de la société dans Administration › Sociétés. »), une ligne par ligne de facture (`natureLigne` = `match_key` sans `opco:`, `quantite` 1, `numeroDossier` = `numero_externe`, `numeroDeca`, `numeroEcheance`, `codificationEcheance`).
  - `TransmitOpcoInvoice::handle()` : ne fait rien si la transmission n'est plus `pending|failed` ; archive absente ou altérée → `failed` « Le PDF archivé de la facture est introuvable ou altéré : rien n'a été transmis. » ; succès → `sent`, `numero_interne_facture`, `etat = TRANSMIS`, `connector_run_id` ; `OpcoFailed` → `failed` + `error`.
  - `OpcoTransmissions::retry(User $by, Models\OpcoInvoiceTransmission $t): void` (seulement `failed`, sinon 409).

- [ ] **Step 1: Write the failing tests**

```php
it('transmits a validated instalment invoice once, with its archived PDF', function () {
    fiValidate($draft); // ValidatedInvoices → job (Queue sync)
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/factures') && str_contains($r->body(), '"siretEmetteur":"98765432400019"'));
    expect(OpcoInvoiceTransmission::query()->sole())->status->toBe('sent')->numero_interne_facture->toBe('FAC-202107150102');
});
it('never transmits the same invoice twice', function () { /* onValidated rejoué → une ligne, un appel */ });
it('sends nothing when the archive no longer matches its fingerprint', function () { /* failed, message */ });
it('offers a retry after a refusal and sends nothing by e-mail', function () { /* 400 → failed ; retry → sent ; Mail::assertNothingSent */ });
it('alerts on a credit note of a transmitted invoice without sending it', function () { /* opco_comment */ });
it('ignores an ordinary invoice', function () { /* draft_key null → rien */ });
```

- [ ] **Step 2: Run** — `pest TransmissionTest` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** — `pest TransmissionTest` → PASS.
- [ ] **Step 5: Commit** — `feat: transmit validated instalment invoices to the OPCO`

---

### Task 14: États des factures transmises et règlements

**Files:**
- Create: `tms/app/Modules/Opco/Transmission/OpcoSettlements.php`
- Modify: `tms/app/Modules/Opco/Sync/OpcoSync.php` (étape factures : `invoiceStates(since: invoices_synced_on − 1 jour)` puis `OpcoSettlements::apply`, puis `invoices_synced_on`)
- Test: `tms/tests/Feature/Opco/SettlementTest.php`

**Interfaces:**
- Consumes: `OpcoClient::invoiceStates` (tâche 3), `AutomaticPayments::record` (tâche 7), `InstalmentInvoices::frozen` (tâche 6), réglage `payment_method_id`.
- Produces: `OpcoSettlements::apply(ConnectorConfig $c, list<InvoiceStateRow> $rows): array{updated: int, payments: int}` — rapproche par `referenceFactureCFA` = numéro de facture (transmissions de cette configuration seulement) ; écrit `etat`, `reference_virement`, `paid_on`, `opco_comment` ; pour les lignes `REGLE` avec `referenceVirement` et `dateReglement`, **groupe par `referenceVirement`** : un règlement (`payer` = destinataire des factures, `company_id` = leur société, `amount_cents` = somme des `montantFacture`, `reference` = `referenceVirement`, `received_on` = `dateReglement`, une affectation par facture = son `montantFacture`) ; source « Synchronisation OPCO » ; pose `paid_cents` et `payment_id`. Sans `payment_method_id` réglé → aucun règlement, `last_error` « Choisissez le mode de règlement des virements dans le connecteur. ». Écart (`montantFacture` ≠ TTC) → règlement du montant reçu, alerte (tâche 15).

- [ ] **Step 1: Write the failing tests**

```php
it('records one payment for a transfer settling two invoices', function () { /* fixture factures-etats : VIR-2024124578, 3000 + 3500 → un Payment de 650000 */ });
it('records the amount received and leaves the difference due', function () { /* montantFacture 2400 pour TTC 2500 → paid_cents 240000, reste dû 10000 */ });
it('does not double a payment typed by hand with the same transfer reference', function () { /* created false, payment_id = existant */ });
it('follows the other states without any payment', function () { /* BLOQUE, REFUSE, RELANCE → etat écrit, opco_comment */ });
it('ignores the invoices of another configuration', function () { /* … */ });
```

- [ ] **Step 2: Run** — `pest SettlementTest` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** — `pest SettlementTest`, `pest OpcoSyncTest` → PASS.
- [ ] **Step 5: Commit** — `feat: follow OPCO invoice states and record transfers`

---

### Task 15: Bloc « OPCO » du dossier

**Files:**
- Create: `tms/app/Modules/Opco/Blocks/OpcoDossierBlock.php`
- Create: `tms/app/Modules/Opco/Alerts/OpcoAlerts.php`
- Create: `tms/app/Modules/Opco/Http/OpcoDossierController.php` (`POST opco/dossiers/{opcoDossier}/refresh` → `SyncOpcoDossier::dispatch`, flash « Actualisation demandée. »)
- Modify: `tms/app/Modules/Opco/OpcoServiceProvider.php` (`DossierBlocks::register('opco.dossier', fn (string $id, User $v) => OpcoDossierBlock::for($id, $v), 25)`)
- Create: `tms/resources/js/components/opco/opco-dossier-block.tsx` ; Modify `tms/resources/js/components/dossier-blocks.tsx` (`'opco.dossier': OpcoDossierBlock`)
- Test: `tms/tests/Feature/Opco/DossierBlockTest.php`

**Interfaces:**
- Consumes: tout ce qui précède ; `DossierBlocks::register` (`Sessions/Public/DossierBlocks.php:37`).
- Produces:
  - `OpcoDossierBlock::for(string $dossierId, User $viewer): ?array` — null sans `DOSSIERS_VIEW` sur le dossier ou sans financement d'un financeur OPCO configuré ; sinon `{title: 'OPCO', empty: '', rows: [], component: 'opco.dossier', props: {dossier_id, fundings: list<{funding_id, funder, linked: ?{id, connector_label, numero_externe, numero_deca, etat, etat_label, engagement_cents, annex_fees, synced_at, last_error}, instalments: list<{id, numero, opens_on, starts_on, ends_on, total_cents, status, status_label, invoice: ?{id, number, url}}>, transmissions: list<{id, invoice_number, status, etat_label, paid_on, paid_cents, opco_comment, error}>, alerts: list<string>}>, can_update: bool, can_bill: bool}}` ; **requêtes en nombre fixe** quel que soit le nombre d'échéances et de transmissions.
  - `OpcoAlerts::for(list<string> $opcoDossierIds): array<string, list<string>>` (lectures groupées) : « Prix du dossier ≠ prise en charge OPCO (… € / … €) », « Le montant de l'échéance n° N a changé à l'OPCO après sa facturation », « Écart de règlement sur la facture … : … reçus pour … », « Dossier OPCO refusé | annulé | rompu », « Avoir émis sur une facture transmise : régularisez sur le portail de l'OPCO », « Facture … bloquée | refusée | relancée par l'OPCO : <commentaire> ».
  - React `OpcoDossierBlock` : en-tête état (`Badge`), numéros, engagement, dernière synchronisation ; tableau des échéances (dates, montant, état, action « Créer le brouillon » si `OPEN` et `can_bill`, « Facturée sur le portail ») ; factures transmises ; alertes (`Alert` existant) ; actions « Relier » (Dialog : numéro externe + DECA → aperçu `preview` → « Relier »), « Délier », « Actualiser », « Transmettre » (si `failed`). Libellés français, tokens `DESIGN.md`.

- [ ] **Step 1: Write the failing tests**

```php
it('shows the OPCO block with states, instalments, transmissions and alerts', function () {
    $this->actingAs($user)->get("/sessions/dossiers/{$d}")->assertInertia(fn ($p) => $p->where('blocks.opco.dossier.props.fundings.0.linked.etat_label', 'Engagé')
        ->where('blocks.opco.dossier.props.fundings.0.instalments.0.status_label', 'Ouverte'));
});
it('hides the block from a user who cannot see the dossier fundings', function () { /* null */ });
it('alerts when the dossier price differs from the OPCO commitment', function () { /* … */ });
it('runs a fixed number of queries whatever the instalments', function () { /* tms-query-budget : 2 vs 12 échéances, même nombre */ });
it('queues a refresh, never calls the API during the request', function () { /* Http::assertNothingSent, Queue::assertPushed SyncOpcoDossier */ });
```

(Clé exacte des props : suivre ce que `DossierBlocks::for` rend — `Sessions/Public/DossierBlocks.php:55` — et l'ajuster dans le test.)

- [ ] **Step 2: Run** — `pest DossierBlockTest` → FAIL.
- [ ] **Step 3: Implement** PHP (bloc, alertes, contrôleur).
- [ ] **Step 4: Implement** le composant React (relire `DESIGN.md`).
- [ ] **Step 5: Run** — `pest DossierBlockTest` → PASS ; `npm run lint && npm run types`.
- [ ] **Step 6: Commit** — `feat: OPCO block on the dossier page`

---

### Task 16: « À traiter » et liste « dossiers OPCO à relier »

**Files:**
- Create: `tms/app/Modules/Opco/Todo/OpcoTodo.php`
- Create: `tms/app/Modules/Opco/Http/OpcoToLinkController.php` (`GET opco/a-relier`) ; `tms/resources/js/pages/opco/to-link.tsx`
- Modify: `tms/app/Modules/Opco/OpcoServiceProvider.php` (`OpcoTodo::register()`)
- Test: `tms/tests/Feature/Opco/OpcoTodoTest.php`

**Interfaces:**
- Consumes: `TodoSources::register(key, group, label, permission, count, link, visible)` (`Core/Todo/TodoSources.php:33`), `Paperwork::allowedDossiers` (`Sessions/Public/Paperwork.php:463`), `InstalmentStatus` (tâche 12), `OpcoAlerts` (tâche 15).
- Produces (groupe « Apprentissage OPCO », chaque compte restreint aux dossiers du périmètre de l'utilisateur) :
  - `opco.to_link` (`DOSSIERS_UPDATE`) « Dossiers OPCO à relier » → `/opco/a-relier` : dossiers OPCO sans financement + financements OPCO non reliés.
  - `opco.open_instalments` (`INVOICES_MANAGE`) « Échéances OPCO ouvertes non facturées » → `/opco/a-relier?echeances=1`.
  - `opco.invoice_issues` (`INVOICES_MANAGE`) « Factures OPCO bloquées, refusées, relancées ou en écart de règlement ».
  - `opco.dossier_issues` (`DOSSIERS_VIEW`) « Dossiers OPCO refusés, annulés ou rompus ».
  - `opco.configuration` (`connectors.manage`) « Connexion OPCO à vérifier (clé CFA expirant sous 30 jours ou refusée) » → `/admin/connectors`.
  - Page `opco/a-relier` : deux tableaux (« Financements OPCO sans dossier relié » : n° de dossier Octopus, apprenti, employeur, lien vers le dossier ; « Dossiers OPCO non reconnus » : OPCO, n° externe, DECA, état — aucun nom), puis les échéances ouvertes si `?echeances=1` ; requêtes en nombre fixe.

- [ ] **Step 1: Write the failing tests**

```php
it('counts the OPCO items to handle within the user scope', function () { /* TodoSources::for($user) : valeurs attendues ; utilisateur « own » ne voit pas le dossier d'autrui */ });
it('warns 30 days before the CFA key expires, then when it is refused', function () { /* travelTo ; last_error 403 */ });
it('lists what is left to link without any personal data of the unknown OPCO dossiers', function () { /* … */ });
it('runs a fixed number of queries for the list', function () { /* tms-query-budget */ });
```

- [ ] **Step 2: Run** — `pest OpcoTodoTest` → FAIL.
- [ ] **Step 3: Implement** PHP puis page React.
- [ ] **Step 4: Run** — `pest OpcoTodoTest` → PASS ; `npm run lint && npm run types`.
- [ ] **Step 5: Commit** — `feat: OPCO items in « À traiter »`

---

### Task 17: Documentation, guide et recette

**Files:**
- Modify: `tms/docs/connectors.md` (section « OPCO (API Convergence) » : un connecteur par OPCO, réglages, secrets, en-têtes, test de connexion, quotas, recette OPCO par OPCO, démarches § 7 de la spec)
- Modify: `tms/docs/finance.md` (facture d'échéance OPCO : brouillon, validation, transmission, avoir à régulariser sur le portail, règlement automatique, « Facturée hors Octopus »)
- Modify: `tms/docs/sessions.md` (bloc OPCO : relier, délier, actualiser)
- Modify: `tms/docs/admin.md` (Sociétés › Établissements)
- Modify: `tms/docs/data-dictionary.md` (vérifier les cinq tables et l'index d'`invoices`)
- Modify: `tms/app/Modules/Finance/CLAUDE.md`, `tms/app/Modules/Sessions/CLAUDE.md` (nouveaux services publics et registres) ; compléter `tms/app/Modules/Opco/CLAUDE.md`
- Modify: `tms/CHANGELOG.md` (`[Non publié]`)
- Test: `tms/tests/Feature/Opco/OpcoEndToEndTest.php`

**Interfaces:**
- Consumes: tout le lot.

- [ ] **Step 1: Write the failing end-to-end test** (faux serveur `Http::fake` bâti sur les exemples de la spécification 3.0.4, aucune donnée réelle)

```php
it('follows a contract from the OPCO dossier to the recorded transfer', function () {
    // configuration AKTO (bascule 2027-01-01) → tms:opco:sync → appairage auto → financement « Accordé »
    // → brouillon automatique de l'échéance 1 → validation → transmission → factures/etats REGLE → Payment, dossier « Soldé » si terminé
});
```

- [ ] **Step 2: Run** — `pest OpcoEndToEndTest` → doit passer sans code nouveau (sinon corriger la tâche fautive).
- [ ] **Step 3: Docs et notes de module.**
- [ ] **Step 4: Run** — `pest tests/Feature/Opco`, `pest tests/Arch`, `pest InstalmentInvoicesTest`, `pest InstalmentValidationTest`, `pest AutomaticPaymentsTest` ; pint et phpstan sur les fichiers du lot.
- [ ] **Step 5: Recette réelle (hors code, par l'utilisateur)** : AKTO, OPCO EP puis Atlas, avec le client OAuth et la clé CFA réels sur l'environnement de recette de chaque OPCO : test de connexion, appairage d'un contrat déposé par l'employeur, une facture transmise et suivie jusqu'au règlement.
- [ ] **Step 6: Commit** — `docs: OPCO connector (lot 1)`

---

### Task 18 (facultative) : Finance › Apprentissage OPCO

**Files:**
- Create: `tms/app/Modules/Opco/Http/OpcoFollowUpController.php` (`GET finance/opco`, droit `OpcoRights::INVOICES_VIEW`) ; `tms/resources/js/pages/opco/index.tsx`
- Modify: menu Finance (là où sont déclarées les entrées de navigation de Finance ; sinon un lien depuis `/opco/a-relier`)
- Test: `tms/tests/Feature/Opco/FollowUpPageTest.php`

**Interfaces:**
- Produces: liste paginée des dossiers OPCO reliés du périmètre (`Paperwork::allowedDossiers`), filtres `opco` (clé de connecteur) et `etat`, colonnes n° dossier Octopus, apprenti, OPCO, état, engagé / facturé / réglé (centimes, `InstalmentInvoices::invoiced`, `paid_cents`) ; requêtes en nombre fixe.

- [ ] **Step 1: Failing tests** — `it('lists the OPCO dossiers with committed, invoiced and paid amounts')`, `it('filters by OPCO and state')`, `it('runs a fixed number of queries per page')`.
- [ ] **Step 2: Run** — `pest FollowUpPageTest` → FAIL.
- [ ] **Step 3: Implement** contrôleur et page.
- [ ] **Step 4: Run** — PASS ; `npm run lint && npm run types`.
- [ ] **Step 5: Commit** — `feat: OPCO apprenticeship follow-up page`
