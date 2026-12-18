# Module Api

API externe `/api/v1` (`routes/api.php`, groupe `api` de `bootstrap/app.php`). Documentation intégrateur : `docs/api.md`.

- **Socle seulement** : clés (`Keys`, table `api_keys`, secret `oct_<prefix>_<40>` haché sha256, comparé par `hash_equals`), interrupteurs (`Switches\ApiSwitches`, `tenants.settings.api.functions`, éteints par défaut), journal (`Calls\ApiCall`, table `api_calls`, jamais de corps ni d'IP en clair, purgé à 12 mois par `tms:api:purge-calls`), contrôle (`Http\AuthenticateApiKey` → `throttle:api-key` → `AuthorizeApiFunction` → `ApiDispatchController` → `LogApiCall`), erreurs JSON françaises (`ApiExceptionRenderer`).
- **Api n'importe aucun module métier.** Chaque module déclare son gestionnaire dans `boot()` : `Api\Public\ApiFunctions::register(clé, fn(Request, ApiCaller): ApiResult)` ; erreurs par `ApiError::of(statut, code, message, champs)`. Clés actuelles : `catalogue.read` (Catalogue), `sessions.read` (Sessions), `candidatures.receive` et `trainee_lists.receive` (Admissions), `figures.read` (Api, `Figures\FiguresHandler`).
- **Chiffres** : `Api\Public\ApiFigures::register(clé, libellé, unité, fn(du, au, ?das))` ; jamais de montant ni de nom. Cache 300 s, clé préfixée par le tenant.
- **Nouvelle fonction** : la déclarer dans `ApiFunctions` (libellé), ajouter la route avec `->defaults('function', '<clé>')`, l'enregistrer dans le module propriétaire, la documenter dans `docs/api.md`.
- Ce que l'API reçoit (personnes) vit dans le module propriétaire (Admissions : `api_receptions`, chiffré, file « Reçues par l'API »), jamais dans Api.
- `ApiCaller` porte `keyId`, `name` et `prescriberOrganisationId` ; `ApiKeyFacts::of(id)` et `ApiSettings::originId()` sont les seules lectures permises aux autres modules.
