# API externe — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** une API `/api/v1` par clé d'accès, pilotée par des interrupteurs par fonction (catalogue, sessions, candidatures, listes de stagiaires, chiffres), avec l'écran Administration › API et la file Admissions « Reçues par l'API ».

**Architecture:** nouveau module `app/Modules/Api` (socle : clés, interrupteurs, journal, authentification, limitation, routes statiques, registre des gestionnaires). Catalogue, Sessions et Admissions déclarent leurs gestionnaires et chiffres dans leur `boot()` par `Api\Public\*` ; Api n'importe aucun de ces modules. Les réceptions vont dans une table d'Admissions relue par un gestionnaire.

**Tech Stack:** Laravel 12 / PHP 8.4, PostgreSQL 17 (RLS), Pest, Inertia + React 19 / TS, shadcn.

**Spec:** `docs/superpowers/specs/2026-12-18-api-externe-design.md` (à lire avant chaque tâche).

## Global Constraints

- Toute table : `uuid id`, `tenant_id uuid not null` (FK `tenants`, cascade), `BelongsToTenant`, `Rls::enable('<table>')` dans la migration. Migrations numérotées après `2027_02_25_000001` : `2027_02_26_000001…`.
- Frontières : Api n'importe ni `Catalogue`, ni `Sessions`, ni `Admissions` (hors `Public` de Crm pour les organisations) ; Admissions n'atteint Api que par `Api\Public\*`. Ajouter `api_keys|api_calls` à une constante `API_TABLES` et `api_receptions` à `ADMISSIONS_TABLES_LIST` de `tests/Arch/ModuleBoundariesArchTest.php`.
- Secret : `oct_<prefix 8>_<40 base62>`, stocké `sha256` hex seulement, comparaison `hash_equals`, affiché une seule fois. Jamais en paramètre d'URL.
- Aucune donnée personnelle dans `api_calls`, les logs ou `audit_logs` (`data` des réceptions chiffré, cast `encrypted:array`, jamais journalisé).
- Réponses JSON en français : erreurs `{"erreur": {"code": "...", "message": "..."}}` ; 401 identique pour clé absente / invalide / révoquée (`code: cle_invalide`, message `Clé d'accès absente ou invalide.`) ; 403 `fonction_fermee` (`Cette fonction n'est pas ouverte pour cette clé.`) ; 422 `donnees_invalides` + `champs` ; 429 `trop_de_requetes` + `Retry-After`.
- Limites : 60 / min par clé (lecture), 30 / min par clé (réception), 30 / min par IP avant authentification ; 200 stagiaires par liste ; message ≤ 5 000 ; `external_ref` ≤ 100 ; période des chiffres ≤ 366 jours ; pagination 50.
- Jours de Paris pour toute date ; montants en centimes (`prix_*_centimes`).
- Interface et docs en français ; commits en anglais conventionnels terminés par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Tests : depuis `tms/` du checkout principal, `W=<worktree>/tms` (skill `tms-worktree-tests`) :
  `docker compose run --rm --no-deps -T -v "$W":/var/www/html -v "$PWD/vendor":/var/www/html/vendor -v "$PWD/.env":/var/www/html/.env:ro app php artisan test --filter=<Nom>` — noté **`PEST <Nom>`** ci-dessous. Jamais deux suites en même temps.

## Review Focus

1. **Clé d'un autre organisme** envoyée sur le domaine de celui-ci → 401 (la recherche sous RLS ne la trouve pas), jamais 403 ni donnée. Test : Tâche 2.
2. **Fonction allumée puis éteinte** alors qu'une clé l'a cochée → 403 immédiat (pas de cache des interrupteurs). Test : Tâche 2.
3. **CSV avec BOM UTF-8, fin de ligne `\r\n`, ligne vide finale, en-têtes en majuscules ou accentués** (`Prénom`) → lu comme le CSV propre ; colonne inconnue ignorée. Test : Tâche 6.
4. **Renvoi d'une liste déjà reçue** (même `reference`) : identique → 200, rien de doublé, `deja_recus` = nombre de lignes ; avec des lignes différentes → 409 `reference_deja_recue` (une référence = un envoi figé), rien reçu. Test : Tâche 6.
5. **Validation d'une réception dont la formation a été désactivée ou la session annulée depuis** → personne créée, candidature créée sans la session annulée et note « Session annulée : non reprise. » ; formation inactive → note `EntryReview::TRAINING_GONE`, pas de candidature. Test : Tâche 7.

---

### Task 1: Module Api, clés d'accès

**Files:**
- Create: `tms/app/Modules/Api/ApiServiceProvider.php`, `tms/app/Modules/Api/Permissions.php`, `tms/app/Modules/Api/Keys/ApiKey.php`, `tms/app/Modules/Api/Keys/ApiKeys.php`, `tms/app/Modules/Api/Public/ApiKeyFacts.php`
- Create: `tms/database/migrations/2027_02_26_000001_create_api_tables.php` (`api_keys`, `api_calls`)
- Modify: `tms/bootstrap/providers.php` (ajouter `ApiServiceProvider` après `ConnectorsServiceProvider`)
- Test: `tms/tests/Feature/Api/ApiKeysTest.php`

**Interfaces:**
- Produces:
  - `ApiKey` (modèle) : `id, tenant_id, name, prefix, secret_hash, functions (array), prescriber_organisation_id ?string, last_used_at, created_by, revoked_at, revoked_by` ; `$hidden = ['secret_hash']` ; `Auditable` avec `$auditIgnore = ['secret_hash','last_used_at']`.
  - `ApiKeys::create(string $name, list<string> $functions, ?string $prescriberOrganisationId, User $by): array{key: ApiKey, secret: string}`
  - `ApiKeys::update(ApiKey $key, string $name, list<string> $functions, ?string $prescriberOrganisationId, User $by): ApiKey`
  - `ApiKeys::revoke(ApiKey $key, User $by): ApiKey` (409 si déjà révoquée)
  - `ApiKeys::authenticate(string $secret): ?ApiKey` (null si format, préfixe, hachage ou révocation ne vont pas ; calcule toujours un sha256)
  - `Api\Public\ApiKeyFacts::of(list<string> $ids): array<string, array{name: string, prescriber_organisation_id: ?string}>` (une requête, clés révoquées comprises)
  - `Permissions::MANAGE = 'api.manage'` (module d'écran `ScreenModule::Admin`, par défaut `admin_organisme`)
- Table `api_calls` : `id, tenant_id, api_key_id ?uuid (FK nullOnDelete), function ?string(40), method string(8), path_pattern string(120), status smallint, duration_ms int, items int default 0, ip_hash string(64), created_at timestampTz` ; index `(tenant_id, created_at)`, `(api_key_id, created_at)`.
- `api_keys` : unique partiel `(tenant_id, name) where revoked_at is null` ; unique `prefix` global (le préfixe est cherché avant le hachage).

- [ ] **Step 1: Write the failing tests** (`ApiKeysTest`)
  - `it('creates a key whose secret is shown once and stored hashed')` : `create('Site web', ['catalogue.read'], null, admin())` → `secret` matche `/^oct_[A-Za-z0-9]{8}_[A-Za-z0-9]{40}$/` ; en base `secret_hash === hash('sha256', $secret)` ; aucune colonne ne contient le secret ; `$key->toArray()` sans `secret_hash` ; ligne d'audit `api.key.created` sans le secret.
  - `it('authenticates the exact secret only')` : secret exact → la clé ; un caractère changé, `oct_x`, chaîne vide → null ; après `revoke` → null ; `last_used_at` non touché par `authenticate`.
  - `it('refuses two active keys with the same name')` → `ValidationException` ; même nom accepté après révocation de la première.
  - `it('drops unknown function keys')` : `['catalogue.read','inconnue']` → `functions === ['catalogue.read']` (liste = `ApiFunctions::KEYS`, Task 2 ; ici une constante `ApiFunctions::KEYS` est créée vide de gestionnaires).
  - `it('never finds a key of another tenant')` : clé créée dans un 2e organisme (`TenantContext::run`) → `authenticate` dans le premier = null.
- [ ] **Step 2:** `PEST ApiKeysTest` → FAIL (classes absentes).
- [ ] **Step 3:** migration, modèle, `ApiKeys` (secret : `Str::random` sur alphabet base62 par `random_int`), `Permissions::registerModule('api', [MANAGE], defaults, labels: [MANAGE => 'Gérer l\'API'], group: 'API', screen: ScreenModule::Admin)`, constante `ApiFunctions::KEYS = ['catalogue.read','sessions.read','candidatures.receive','trainee_lists.receive','figures.read']` dans `tms/app/Modules/Api/Public/ApiFunctions.php`.
- [ ] **Step 4:** migrer (`migrate --database=pgsql_owner` via le même montage), `PEST ApiKeysTest` → PASS ; `PEST TenancyArchTest` → PASS.
- [ ] **Step 5:** commit `feat(api): access keys hashed and revocable`.

### Task 2: Socle HTTP — interrupteurs, authentification, limitation, journal

**Files:**
- Create: `tms/app/Modules/Api/Public/ApiFunctions.php` (registre), `tms/app/Modules/Api/Public/ApiCaller.php`, `tms/app/Modules/Api/Public/ApiResult.php`, `tms/app/Modules/Api/Public/ApiError.php`, `tms/app/Modules/Api/Switches/ApiSwitches.php`, `tms/app/Modules/Api/Http/AuthenticateApiKey.php`, `tms/app/Modules/Api/Http/AuthorizeApiFunction.php`, `tms/app/Modules/Api/Http/LogApiCall.php`, `tms/app/Modules/Api/Http/ApiDispatchController.php`, `tms/routes/api.php`
- Modify: `tms/bootstrap/app.php` (groupe `api` dans `then:`, rendu JSON des exceptions sous `api/*`), `tms/app/Modules/Core/Tenancy/ResolveTenant.php` (JSON 404/503 quand `$request->is('api/*')`), `tms/app/Providers/RateLimitServiceProvider.php` (`api-key`, `api-auth`)
- Test: `tms/tests/Feature/Api/ApiAuthTest.php`

**Interfaces:**
- Consumes: `ApiKeys::authenticate`, `ApiKey`.
- Produces:
  - `ApiFunctions::register(string $key, string $label, string $description, Closure(Request, ApiCaller): ApiResult $handler): void`, `labels(): array<string,string>`, `handler(string $key): ?Closure`, `KEYS`.
  - `ApiCaller` (readonly) : `keyId`, `name`, `prescriberOrganisationId`.
  - `ApiResult::ok(array $body, int $items = 0, int $status = 200): self` ; propriétés `body`, `items`, `status`.
  - `ApiError::of(int $status, string $code, string $message, array $fields = []): HttpResponseException` (corps de la convention).
  - `ApiSwitches::enabled(string $key): bool`, `all(): list<string>`, `set(string $key, bool $on, User $by): void` (`tenants.settings.api.functions`, relu à chaque appel, audit `api.function.enabled|disabled`), `setOrigin(?string $id, User $by): void` (`tenants.settings.api.origin_id`, audit `api.origin.updated`).
  - `Api\Public\ApiSettings::originId(): ?string` (lecture pour Admissions).
  - Routes (nom `api.<fn>`, `->defaults('function', '<clé>')`) : `GET moi` (sans fonction), `GET formations`, `GET formations/{id}`, `GET sessions`, `POST candidatures`, `POST listes-stagiaires`, `GET chiffres`. Groupe : `prefix('api/v1')`, middleware `[ResolveTenant, LogApiCall, throttle:api-auth, AuthenticateApiKey, AuthorizeApiFunction, throttle:api-key]`, sans session, cookie ni CSRF.
  - Attributs de requête : `api.caller` (`ApiCaller`), `api.function`, `api.items` (posé par le contrôleur depuis `ApiResult`).
  - `GET /api/v1/moi` → `{"cle": {"nom": "...", "debut": "oct_<prefix>"}, "fonctions": [{"cle": "...", "libelle": "..."}]}` (fonctions cochées ET allumées).
  - Limiteur `api-key` : 30/min si la fonction finit par `.receive`, sinon 60/min, clé `api-key:<id>` ; `api-auth` : 30/min par IP, n'est compté qu'en cas d'échec (`RateLimiter::hit` dans `AuthenticateApiKey` sur 401, et `tooManyAttempts` vérifié avant) — mon choix pour ne pas brider un site légitime.
  - `LogApiCall` (terminable) : insère `api_calls` (`path_pattern` = `$request->route()?->uri()`, `ip_hash` = `hash_hmac('sha256', $ip, config('app.key'))`) ; met `api_keys.last_used_at` (au plus une écriture par minute par clé).

- [ ] **Step 1: Write the failing tests** (`ApiAuthTest`, `tenantOnHost('of.example.test')` + `config(['tms.mode' => 'multi'])`, appels `getJson('http://of.example.test/api/v1/moi', ['Authorization' => "Bearer $secret"])`)
  - `it('answers 401 the same way without key, with a wrong key or a revoked key')` : trois cas → 401, corps identique `{"erreur":{"code":"cle_invalide",...}}`.
  - `it('refuses a key passed in the query string')` : `?cle=<secret>` → 401.
  - `it('refuses a key of another tenant on this host')` → 401.
  - `it('opens a function only when switched on and ticked')` : route de test `catalogue.read` (gestionnaire factice enregistré dans le test) : cochée+éteinte → 403 `fonction_fermee` ; allumée+non cochée → 403 ; les deux → 200 ; puis `ApiSwitches::set(..., false)` → 403 à l'appel suivant.
  - `it('lists the open functions on /moi')`.
  - `it('throttles per key')` : 61e GET en une minute → 429 `trop_de_requetes` + en-tête `Retry-After` ; une autre clé → 200.
  - `it('blocks an IP after 30 failed attempts')` → 31e essai, même avec une bonne clé → 429.
  - `it('logs each call without body nor query')` : appel `GET …/moi?email=lea@example.org` → une ligne `api_calls` (`status` 200, `path_pattern` `api/v1/moi`, `ip_hash` 64 hex), et aucune colonne ne contient `lea@example.org` ; un 401 est journalisé avec `api_key_id` null.
  - `it('answers JSON for an unknown host')` → 404 JSON `organisme_introuvable`.
  - `it('answers a validation error in the convention')` : gestionnaire factice qui `validate` → 422 `{"erreur":{"code":"donnees_invalides","message":"Les données envoyées sont invalides.","champs":{...}}}`.
- [ ] **Step 2:** `PEST ApiAuthTest` → FAIL.
- [ ] **Step 3:** implémenter les fichiers ci-dessus ; `ApiDispatchController::__invoke(Request $request)` lit `api.function`, appelle le gestionnaire (`404 fonction_inconnue` s'il n'y en a pas), pose `api.items`, renvoie `response()->json($result->body, $result->status)`.
- [ ] **Step 4:** `PEST ApiAuthTest` puis `PEST ApiKeysTest` → PASS.
- [ ] **Step 5:** commit `feat(api): authenticated, throttled and logged /api/v1 group`.

### Task 3: Écran Administration › API

**Files:**
- Create: `tms/app/Modules/Api/Admin/ApiAdminController.php`, `tms/routes/api-admin.php` (chargé par `routes/web.php` comme les autres), `tms/resources/js/pages/admin/api.tsx`
- Modify: `tms/resources/js/components/app-sidebar.tsx` (entrée « API » du module Admin, droit `api.manage`), `tms/routes/web.php`
- Test: `tms/tests/Feature/Api/ApiAdminTest.php`

**Interfaces:**
- Consumes: `ApiKeys`, `ApiSwitches`, `ApiFunctions::labels()`, `Crm\Public\Fiches::searchOrganisations|organisationLabels`, `ReferenceItem::options(ReferenceList::ContactOrigin)`.
- Produces (routes `auth` + `can:api.manage`, préfixe `admin/api`, noms `admin.api.*`) : `GET /` `index` ; `PUT functions/{key}` `functions.update` (`on: bool`) ; `PUT origin` `origin.update` ; `POST keys` `keys.store` ; `PUT keys/{key}` `keys.update` ; `DELETE keys/{key}` `keys.revoke` ; `GET organisations?q=` `organisations` (JSON, 10 résultats).
- Props `index` : `base_url` (`TenantUrl` + `/api/v1`), `functions: list<{key,label,description,method,path,on}>`, `keys: list<{id,name,prefix,functions,prescriber:{id,label}|null,last_used_at,created_at,revoked_at}>`, `calls: list<{at,key_name,function_label,status,duration_ms,items}>` (100 dernières, filtres `key`, `function`, `status` en query), `origin_id`, `origin_options`, `new_secret` (flash, une fois).
- UI : `DESIGN.md` relu avant ; `Switch` shadcn par fonction ; tableau des clés ; boîte de création avec le secret et bouton Copier, texte « Copiez cette clé maintenant : elle ne sera plus affichée. » ; badge « éteinte pour l'organisme » sur une fonction cochée mais éteinte ; confirmation de révocation « Révoquer la clé « {nom} » ? Les outils qui l'utilisent n'auront plus accès. ».

- [ ] **Step 1: Write the failing tests**
  - `it('needs api.manage')` : `assistant()` → 403 sur `index`, `keys.store` ; `admin()` → 200.
  - `it('shows the secret once after creating a key')` : `post keys.store` → redirect ; `get index` → prop `new_secret` présente ; 2e `get index` → `new_secret` null.
  - `it('switches a function on and off with an audit line')`.
  - `it('revokes a key')` → `revoked_at` posé, ligne reste listée « Révoquée ».
  - `it('links a key to a CRM organisation as prescriber')` : `prescriber_organisation_id` d'une organisation existante accepté ; id inconnu → 422.
  - `it('sets the origin of received candidatures')` : valeur du référentiel `contact_origin` acceptée ; valeur d'une autre liste → 422.
  - `it('lists recent calls without personal data')`.
- [ ] **Step 2:** `PEST ApiAdminTest` → FAIL.
- [ ] **Step 3:** contrôleur, routes, page React, entrée de menu.
- [ ] **Step 4:** `PEST ApiAdminTest` et `PEST SidebarModulesTest` → PASS ; front : `npm run lint && npm run types` (montage worktree) → vert.
- [ ] **Step 5:** commit `feat(api): Administration › API screen`.

### Task 4: Fonction `catalogue.read`

**Files:**
- Create: `tms/app/Modules/Catalogue/Public/ApiCatalogue.php`
- Modify: `tms/app/Modules/Catalogue/CatalogueServiceProvider.php` (`ApiFunctions::register('catalogue.read', 'Lire le catalogue des formations', …)` dans `boot()`)
- Test: `tms/tests/Feature/Api/ApiCatalogueTest.php`

**Interfaces:**
- Produces: `ApiCatalogue::list(?string $dasId, int $page): array{formations: list<array>, page: int, pages: int, total: int}` ; `ApiCatalogue::show(string $id): ?array`. Champs exacts de la spec § 5.2 (`id, code, intitule, das{id,libelle}, duree_heures, duree_jours, public, prerequis, prix_entreprise_centimes, prix_particulier_centimes, code_rncp, code_rs, modifiee_le` ; détail + `description, objectifs, methodes, evaluation, sanction, accessibilite, modalites_acces, resultats`). Tri par `intitule`.
- Le gestionnaire distingue liste / détail par le paramètre de route `id`.

- [ ] **Step 1: Write the failing tests**
  - `it('lists active trainings only, paginated by 50')` : 51 actives + 1 inactive → page 1 : 50 éléments, `total` 51, `pages` 2 ; l'inactive n'apparaît jamais.
  - `it('exposes exactly the public fields')` : clés du 1er élément === liste ci-dessus ; pas de `custom_values`, `competences`, `is_active`.
  - `it('filters by das')`.
  - `it('shows the detail of an active training and 404 for an inactive one')` → `404 introuvable`.
  - `it('records the number of items in the call log')` : `api_calls.items` = 50.
- [ ] **Step 2:** `PEST ApiCatalogueTest` → FAIL. **Step 3:** implémenter. **Step 4:** PASS + `PEST ModuleBoundariesArchTest`.
- [ ] **Step 5:** commit `feat(api): read the training catalogue`.

### Task 5: Fonction `sessions.read`

**Files:**
- Create: `tms/app/Modules/Sessions/Public/ApiSessions.php`
- Modify: `tms/app/Modules/Sessions/SessionsServiceProvider.php` (enregistrement)
- Test: `tms/tests/Feature/Api/ApiSessionsTest.php`

**Interfaces:**
- Produces: `ApiSessions::upcoming(array{formation?: ?string, das?: ?string, du?: ?string, au?: ?string} $filters, int $page): array{sessions: list<array>, page: int, pages: int, total: int}`. Règle : `kind = inter`, statut `planned|confirmed` (pas annulée), `starts_on >= aujourd'hui (Paris)` et dans `[du, au]` si fournis, tri `starts_on, title`. Champs § 5.3 ; `inscrits` = dossiers vivants comptés comme `SessionLookup::enrolmentsOfSessions` (une requête groupée pour la page) ; `places_libres = max(0, capacite − inscrits)` ou null ; `lieu` = `location_text` ou ville de la salle, jamais l'entreprise.
- `du`/`au` invalides → 422 ; `au < du` → 422.

- [ ] **Step 1: Write the failing tests**
  - `it('lists upcoming inter sessions with free seats')` : capacité 12, 5 dossiers vivants, 1 dossier à la corbeille → `inscrits` 5, `places_libres` 7.
  - `it('never lists intra, individual, cancelled or past sessions')`.
  - `it('gives null seats without capacity and never a negative number')` (capacité 3, 4 inscrits → 0).
  - `it('starts today in Paris')` : `travelTo('2026-12-18 23:30', 'Europe/Paris')` → session du 18/12 listée.
  - `it('runs a constant number of queries')` (skill `tms-query-budget`) : 3 puis 30 sessions → même nombre de requêtes.
- [ ] **Step 2-4:** FAIL → implémenter → PASS (+ arch).
- [ ] **Step 5:** commit `feat(api): read upcoming sessions and free seats`.

### Task 6: Réception — candidatures et listes de stagiaires

**Files:**
- Create: `tms/database/migrations/2027_02_26_000002_create_api_receptions.php`, `tms/app/Modules/Admissions/ApiReceptions/ApiReception.php`, `tms/app/Modules/Admissions/ApiReceptions/ReceptionPayload.php`, `tms/app/Modules/Admissions/ApiReceptions/ReceptionIntake.php`, `tms/app/Modules/Admissions/ApiReceptions/TraineeListCsv.php`
- Modify: `tms/app/Modules/Admissions/AdmissionsServiceProvider.php` (enregistre `candidatures.receive` et `trainee_lists.receive`), `tests/Arch/ModuleBoundariesArchTest.php` (`api_receptions` dans `ADMISSIONS_TABLES_LIST`)
- Test: `tms/tests/Feature/Api/ApiReceptionIntakeTest.php`

**Interfaces:**
- Table `api_receptions` (§ 5.4) : `id, tenant_id, kind string(20) CHECK in ('candidature','trainee_list'), batch_id ?uuid, api_key_id uuid (FK api_keys, restrict), external_ref ?string(100), training_id ?uuid, training_session_id ?uuid, data text null, status string(10) CHECK in ('pending','validated','discarded') default pending, consent_at timestampTz, received_at timestampTz, reviewed_by ?uuid, reviewed_at, discard_reason ?string(300), person_id ?uuid index, candidature_id ?uuid, timestampsTz` , `batch_ref ?string(100)` (référence du lot) ; unique partiel `(api_key_id, external_ref) where kind = 'candidature' and external_ref is not null`. L'idempotence d'un lot (plusieurs lignes portent le même `batch_ref`) se vérifie sous `Cache::lock("tenant:<id>:api-batch:<key>:<ref>", 10)` puis lecture des lignes existantes (mon choix : pas de contrainte SQL exprimable par lot).
- `ApiReception` : `BelongsToTenant`, `HasUuids`, cast `data => 'encrypted:array'`, non `Auditable`.
- `ReceptionPayload::person(array $row, string $prefix = ''): array` — règles et correspondance des noms (`civilite→civility` (`Mme|M.` → valeurs `EntryForm`), `prenom→first_name`, `nom→last_name`, `email`, `telephone→mobile`, `date_naissance→birth_date` (AAAA-MM-JJ, passée), `adresse→address_line1`, `code_postal→postal_code`, `ville→city`, `message` (≤ 5 000), `reference` (≤ 100)) ; obligatoires `prenom`, `nom`, et `email` ou `telephone`.
- `ReceptionIntake::candidature(array $input, ApiCaller $caller): ApiResult` → 201 `{"id","statut":"a_verifier"}` ou 200 si `reference` déjà reçue pour cette clé (même id).
- `ReceptionIntake::traineeList(array $meta, list<array> $rows, ApiCaller $caller): ApiResult` → 201 `{"lot","recus","deja_recus":0}` ; 200 `{"lot","recus":0,"deja_recus":n}` si la `reference` de lot est connue et que les lignes sont les mêmes (même nombre et mêmes `reference`/nom+prénom) ; sinon 409 `reference_deja_recue`.
- Formation : `formation_id` ou `formation_code` → `Catalogue\Trainings` (active, sinon 422 `champs.formation`) ; `session_id` → `Sessions\Public\SessionLookup::many([$id])` : session de cette formation, non annulée (sinon 422). Formation obligatoire pour une liste.
- `TraineeListCsv::parse(string $body): list<array<string,string>>` : `;`, UTF-8 (BOM retiré), `\r\n` toléré, lignes vides ignorées, en-têtes normalisés (minuscules, accents retirés, espaces → `_`) ; > 200 lignes → 422 `trop_de_lignes`.
- Validation tout ou rien : 422 avec `champs` = `{"stagiaires.3.email": "..."}` (JSON) ou `{"ligne 4.email": ...}` (CSV, n° de ligne du fichier en-tête compris).

- [ ] **Step 1: Write the failing tests**
  - `it('receives a candidature encrypted and pending')` : 201 ; ligne `pending`, `consent_at` posé ; `DB::table('api_receptions')->value('data')` ne contient pas `Martin` ; aucune `Person` ni `Candidature` créée.
  - `it('requires consent, names and a contact')` : sans `consentement` → 422 `champs.consentement` ; sans email ni téléphone → 422.
  - `it('is idempotent by reference')` : deux POST même `reference` → 201 puis 200, même `id`, une seule ligne ; même référence par une autre clé → 201.
  - `it('checks the training and the session')` : formation inactive → 422 ; session d'une autre formation → 422 ; session annulée → 422.
  - `it('receives a JSON list all or nothing')` : 3 lignes dont une sans nom → 422 `champs.stagiaires.1.nom`, 0 ligne en base ; corrigé → 201 `recus` 3, trois lignes même `batch_id`.
  - `it('receives a CSV list with BOM, CRLF and accented headers')` : en-têtes `Civilité;Prénom;Nom;E-mail;Téléphone` → 201, 2 lignes (Review Focus 3).
  - `it('refuses more than 200 trainees')` → 422 `trop_de_lignes`.
  - `it('replays a list by reference without doubling')` (Review Focus 4).
  - `it('needs a training for a list')` → 422.
- [ ] **Step 2-4:** FAIL → implémenter → PASS ; `PEST ModuleBoundariesArchTest TenancyArchTest`.
- [ ] **Step 5:** commit `feat(admissions): receive candidatures and trainee lists through the API`.

### Task 7: File « Reçues par l'API » — vérification

**Files:**
- Create: `tms/app/Modules/Admissions/Support/PersonComparison.php` (extrait de `EntryReview` : `LABELS`, `REFERENCES`, `differences(array $crm, array $data): list<…>`), `tms/app/Modules/Admissions/ApiReceptions/ReceptionReview.php`, `tms/app/Modules/Admissions/ApiReceptions/ReceptionController.php`, `tms/app/Modules/Admissions/ApiReceptions/ReceptionGdpr.php`, `tms/resources/js/pages/admissions/api-receptions/index.tsx`
- Modify: `tms/app/Modules/Admissions/InfoMeetings/EntryReview.php` (utilise `PersonComparison`, comportement inchangé), `tms/app/Modules/Admissions/Permissions.php` (`API_RECEPTIONS_REVIEW = 'admissions.api_receptions.review'`, périmètre `das|all`, prérequis `candidatures.view` + `candidatures.create`, défauts `admin_organisme`, `direction`), `tms/routes/admissions.php`, `AdmissionsServiceProvider` (Todo `admissions.api_receptions`, `FicheLinks::registerMerge|registerAnonymisation|registerExport('admissions.api_receptions', …)`), `Admissions/…/PurgeCommand` de `tms:admissions:purge` (réceptions `pending` reçues il y a plus de 6 mois → `discarded`, `data` null, motif « Non traitée en 6 mois »), menu Admissions (`app-sidebar.tsx`).
- Test: `tms/tests/Feature/Api/ApiReceptionReviewTest.php` ; `PEST EntryReview` reste vert.

**Interfaces:**
- Consumes: `ApiReception`, `Api\Public\ApiKeyFacts::of`, `Api\Public\ApiSettings::originId()` (Task 2), `Crm\Public\Trainees::similar|comparable|create|complete|addDas|mayView|mayUpdate`, `CandidatureWriter::create`, `Catalogue\Trainings::find`, `Sessions\Public\SessionLookup::many`.
- Produces:
  - `ReceptionReview::preview(ApiReception $r, ?string $personId, User $by): array` (même forme que `EntryReview::preview`).
  - `ReceptionReview::validate(ApiReception $r, array{person_id?: ?string, replace?: list<string>} $choice, User $by): array{reception: ApiReception, notes: list<string>}` : sous verrou ; 409 `EntryReview::NOT_PENDING` si traitée ; personne créée ou complétée (DAS de la formation ajouté) ; candidature `CandidatureWriter::create([person_id, training_id, target_session_id (si non annulée, sinon note « Session annulée : non reprise. »), origin_id = ApiSettings::originId() si encore active, prescriber_organisation_id = clé.prescriber si l'organisation existe (`Fiches::organisation`), prescription_number = external_ref ou batch_ref si prescripteur, responsible_user_id = $by])` ; formation inactive → note `TRAINING_GONE` sans candidature ; puis `status validated`, `data` null, `person_id`, `candidature_id`.
  - `ReceptionReview::discard(ApiReception $r, ?string $reason, User $by)`, `validateAllWithoutSimilar(?string $batchId, User $by): int`.
  - Périmètre : liste/compteur filtrés par DAS de la formation (`AdmissionsVisibility::allowsDas` ; sans formation → `all` seulement) ; hors périmètre → 404.
  - Routes `admissions.api-receptions.index|show|validate|discard|validate-all` sous `admissions/recues-api`.

- [ ] **Step 1: Write the failing tests**
  - `it('validates a reception into a new person and a new candidature')` : candidature `identified`, `training_id`, `target_session_id`, `origin_id` réglé ; `data` null après.
  - `it('sets the key prescriber and the list reference on the candidature')`.
  - `it('completes a similar person instead of creating one')`.
  - `it('skips a cancelled session and an inactive training with a note')` (Review Focus 5).
  - `it('refuses to validate twice')` → 409.
  - `it('discards and erases the data')`.
  - `it('hides receptions of another DAS')` : utilisateur périmètre `das` → 404 sur `show`, absent de la liste et du compteur « À traiter ».
  - `it('purges pending receptions after 6 months')`.
  - `it('anonymises and exports the receptions of a person')` (lignes validées liées par `person_id` : `discard_reason` effacé ; export : date, type, clé, statut).
  - `EntryReview` : tests existants inchangés et verts.
- [ ] **Step 2-4:** FAIL → implémenter (back puis page React, `DESIGN.md`) → PASS ; `npm run lint && npm run types`.
- [ ] **Step 5:** commit `feat(admissions): review queue for API receptions`.

### Task 8: Fonction `figures.read`

**Files:**
- Create: `tms/app/Modules/Api/Public/ApiFigures.php`, `tms/app/Modules/Api/Figures/FiguresHandler.php`, `tms/app/Modules/Sessions/Public/ApiSessionFigures.php`, `tms/app/Modules/Admissions/ApiReceptions/CandidatureFigures.php`
- Modify: `ApiServiceProvider` (enregistre `figures.read` → `FiguresHandler`), `SessionsServiceProvider`, `AdmissionsServiceProvider`
- Test: `tms/tests/Feature/Api/ApiFiguresTest.php`

**Interfaces:**
- Produces: `ApiFigures::register(string $key, string $label, string $unit, Closure(CarbonImmutable $from, CarbonImmutable $to, ?string $dasId): array{valeur: int|float|null, detail?: list<array{libelle: string, valeur: int|float}>}): void` ; unités `nombre|pourcent`.
- Déclarés : Sessions → `sessions.a_venir` (non annulées, inter + intra, commençant dans la période), `sessions.places_prevues` (somme des capacités renseignées), `sessions.inscrits` (dossiers vivants de ces sessions), `sessions.taux_remplissage` (inscrits / places des sessions **avec** capacité × 100, 1 décimale, null si 0 place) ; Admissions → `candidatures.recues` (créées dans la période), `candidatures.par_etape` (même ensemble, `detail` par libellé de `CandidatureStatus`, étapes à 0 omises).
- `FiguresHandler` : `du`, `au` (défaut : mois de Paris en cours), `au >= du`, ≤ 366 jours sinon 422 ; `das` facultatif ; cache 300 s `tenant:<id>:api:figures:<sha1(du|au|das)>` ; réponse § 5.5.

- [ ] **Step 1: Write the failing tests**
  - `it('computes the figures on a known set')` : 2 sessions (capacités 10 et null, 6 et 2 inscrits) + 1 annulée → `a_venir` 2, `places_prevues` 10, `inscrits` 8, `taux_remplissage` 60.0 ; 3 candidatures dont 1 admise → `recues` 3, `par_etape` `[{Identifié,2},{Admis,1}]`.
  - `it('defaults to the current Paris month and refuses more than 366 days')`.
  - `it('filters by das')`.
  - `it('runs a constant number of queries')`.
  - `it('never exposes amounts nor names')` : aucune clé `*_centimes`, aucune valeur chaîne hors `libelle`.
- [ ] **Step 2-4:** FAIL → implémenter → PASS (+ arch).
- [ ] **Step 5:** commit `feat(api): read figures for an external dashboard`.

### Task 9: Purge du journal, documentation, vérifications finales

**Files:**
- Create: `tms/app/Modules/Api/Calls/PurgeApiCalls.php` (commande `tms:api:purge-calls`, `ForEachTenant`, supprime `created_at < now - 12 mois`, planifiée 4 h 20 dans `routes/console.php`), `tms/app/Modules/Api/CLAUDE.md`, `tms/docs/api.md`
- Modify: `tms/docs/admin.md` (section « API »), `tms/docs/admissions.md` (« Reçues par l'API »), `tms/docs/data-dictionary.md` (`api_keys`, `api_calls`, `api_receptions`), `tms/CHANGELOG.md` (`[Non publié]`), guide par rôle si `UserGuideCoverageTest` l'exige
- Test: `tms/tests/Feature/Api/PurgeApiCallsTest.php`

- [ ] **Step 1:** test `it('purges calls older than 12 months')` (13 mois supprimé, 11 mois gardé, autre organisme intact) → FAIL → implémenter → PASS ; commit `feat(api): purge the call log after 12 months`.
- [ ] **Step 2:** `api.md` : principe (serveur à serveur, jamais de clé dans du JavaScript de navigateur), création de clé, en-tête, chaque adresse avec paramètres, réponse type et exemple `curl`, exemple CSV, idempotence, codes d'erreur, limites.
- [ ] **Step 3:** `admin.md`, `admissions.md`, `data-dictionary.md`, `Api/CLAUDE.md`, CHANGELOG ; commit `docs(api): admin, API and admissions guides`.
- [ ] **Step 4:** vérifications : `PEST Api` (dossier `tests/Feature/Api`), `PEST InfoMeetings`, `php artisan test tests/Arch` ; pint sur les fichiers modifiés ; phpstan sur `app/Modules/Api` + fichiers touchés ; front `npm run lint && npm run types && npm run build`. Tout vert, sortie copiée dans le compte rendu.
- [ ] **Step 5:** commit éventuel `chore: pint`.
