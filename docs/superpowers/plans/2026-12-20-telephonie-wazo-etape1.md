# Téléphonie Wazo, étape 1 : connexion et liaison des utilisateurs

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** un administrateur configure l'accès au Wazo, le teste, et relie chaque utilisateur Octopus à son utilisateur Wazo.

**Architecture:** l'adaptateur `Connectors\Wazo` parle seul HTTP et rend des objets neutres. Le module `Telephonie` garde la liaison des utilisateurs (`phone_extensions`) et sa page d'administration. Ni relève ni appel dans cette étape.

**Tech Stack:** Laravel 12, Inertia React, PostgreSQL RLS, Pest.

**Spec:** `docs/superpowers/specs/2026-12-20-telephonie-wazo-design.md`, § 5, 6 (`phone_extensions`), 9 (administration), 12, 14.1. Les étapes 2 à 4 seront planifiées après l'essai de celle-ci sur le standard réel.

## Global Constraints

- HTTPS seulement, certificat toujours vérifié, adresses épinglées, aucune redirection.
- Aucun secret, jeton, numéro ni texte brut du serveur dans un message, un journal ou une page.
- Messages en français ; migration numérotée après `2027_02_26_000002` ; table avec `tenant_id`, RLS, `BelongsToTenant`.
- `Connectors\Wazo` n'importe que `Core` et `Connectors` ; `Telephonie` seulement `Core`, `Connectors\Core`, `Connectors\Wazo`, `Crm\Public`.

## Review Focus

1. Wazo répond 401 aussi bien pour un jeton périmé que pour un droit manquant : le message nomme le droit, pas le mot de passe.
2. Certificat privé du Wazo : accepté seulement s'il est signé par l'autorité saisie ; jamais de vérification coupée.
3. Utilisateur Wazo supprimé ou serveur changé : la page l'indique et n'efface rien sans geste.
4. Deux utilisateurs reliés au même poste, ou poste encore tenu par un compte désactivé : erreur claire, jamais une erreur 500.
5. Wazo injoignable à l'ouverture de la page : la page s'affiche avec les liaisons en lecture seule.

## Task 1 : client et connecteur

**Files:** créer `Connectors/Wazo/{WazoAddress,WazoCaCertificate,WazoClient,WazoConnector,WazoFailed,WazoRetryLater}.php`, `Connectors/Wazo/Data/PhoneUser.php`, `Connectors/Core/HasRelatedPages.php` ; modifier `ConnectorsServiceProvider`, `ConnectorController::edit`, `pages/admin/connectors/edit.tsx`. Tests : `tests/Feature/Connectors/{WazoClientTest,WazoConnectorTest}.php`, `Support/wazo.php`.

**Produces:**
- `WazoClient::token(ConnectorConfig, bool $fresh = false): string`, `version(ConnectorConfig): string`, `users(ConnectorConfig): list<PhoneUser>`, `checkCallLog(ConnectorConfig): void`, `mayCall(ConnectorConfig): bool` ; lèvent `WazoFailed` (`configuration: bool`) ou `WazoRetryLater`.
- `PhoneUser(string $id, string $name, ?string $email, ?string $extension)`.
- `HasRelatedPages::relatedPages(): list<array{label: string, href: string}>`.

- [ ] Tests : jeton mis en cache puis renouvelé une fois sur 401 ; droit manquant nommé ; identifiants refusés ; 5xx et coupure = `WazoRetryLater` ; adresse interne, http, chemin refusés ; certificat invalide refusé à l'enregistrement ; utilisateurs sur plusieurs pages ; test de connexion complet, sans droit d'appel, sans journal ; secrets jamais rendus ; changement d'adresse = mot de passe à ressaisir.
- [ ] Les voir échouer, coder, les voir passer, committer.
- [ ] Essai réel du certificat privé contre un serveur HTTPS local (accepté avec son autorité, refusé sans).

## Task 2 : liaison des utilisateurs

**Files:** créer `Telephonie/{TelephonieServiceProvider,PhoneSystem,CLAUDE.md}`, `Telephonie/Extensions/{PhoneExtension,PhoneExtensions}.php`, `Telephonie/Http/PhoneExtensionController.php`, `routes/telephonie.php`, migration `2027_02_27_000001_create_phone_extensions.php`, `pages/admin/telephonie/extensions.tsx`. Tests : `tests/Feature/Telephonie/PhoneExtensionsTest.php`, `ModuleBoundariesArchTest`.

**Produces:** `PhoneExtension` (`user_id`, `phone_user_id`, `phone_name`) ; `PhoneExtensions::page(): array`, `save(array $links): void` ; routes `telephonie.extensions.edit` et `.update` (`/admin/telephonie/postes`, droit `connectors.manage`).

- [ ] Tests : proposition par e-mail identique, jamais enregistrée seule ; enregistrement, changement, retrait ; même poste deux fois refusé ; poste d'un compte désactivé repris ; utilisateur Wazo inconnu refusé ; Wazo injoignable ; droit exigé ; isolation entre organismes.
- [ ] Les voir échouer, coder, les voir passer, committer.

## Task 3 : documentation et contrôles

- [ ] `docs/connectors.md` (compte Wazo, droits, certificat), `docs/admin.md`, `docs/data-dictionary.md`, `CHANGELOG.md`.
- [ ] Pest `tests/Feature/Connectors tests/Feature/Telephonie tests/Arch`, pint, phpstan, lint, types, build.
