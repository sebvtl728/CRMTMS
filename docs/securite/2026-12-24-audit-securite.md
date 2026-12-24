# Audit de sécurité d'Octopus-ERP avant la mise en ligne

Date : 24 décembre 2026. Branche : `claude/security-hardening-d8981a` (base : `main` en 0.16.17).
Périmètre : l'application `tms/`, ses scripts d'exploitation (`tms/ops/`), son image Docker et tout l'historique git.

## Synthèse

| # | Point | État |
|---|-------|------|
| 1 | Authentification, hachage, 2FA | Déjà en place |
| 2 | Secrets côté serveur seulement | Déjà en place |
| 3 | Isolation des données (RLS, périmètres) | Déjà en place, **un contournement corrigé** (point 10) |
| 4 | HTTPS forcé | Déjà en place |
| 5 | Validation serveur des formulaires | Déjà en place |
| 6 | XSS et CSP | Déjà en place |
| 7 | Injection SQL | Déjà en place |
| 8 | Limites de tentatives, CSRF | **Corrigé** (réinitialisation du mot de passe) |
| 9 | Cookies de session, liens de réinitialisation | Déjà en place (preuves ajoutées) |
| 10 | Envois de fichiers | **Corrigé** (route `storage/{path}`) |
| 11 | Administration, montants recalculés | Déjà en place (preuve ajoutée) |
| 12 | Mode debug en production | Déjà en place |
| 13 | Paquets vulnérables, dépendances inutiles | **Corrigé** |
| 14 | Secrets dans l'historique git | Rien trouvé : aucune clé à régénérer |

Deux vrais manques ont été trouvés et corrigés, chacun avec un test écrit d'abord (rouge, puis vert) :

1. **Mot de passe oublié sans limite par adresse IP.** Une même machine pouvait demander des liens pour tous les comptes, sans fin.
2. **Route `storage/{path}` ouverte sur le disque des organismes.** L'option `serve` de Laravel était active sur le disque `local`, celui de `TenantStorage`. Elle ajoutait `GET` et `PUT /storage/{path}` : avec une URL signée, on lisait ou écrivait les fichiers de **tous** les organismes, hors RLS. Aucune URL de ce type n'était créée par l'application, donc pas d'exploitation connue, mais une fuite de `APP_KEY` aurait suffi.

Les dépendances vulnérables ont aussi été mises à jour (point 13).

Commits :

- `3e9f4612` fix: throttle password reset requests per address
- `638e663a` fix: never serve the tenant disk through signed storage URLs
- `54605e63` test: prove login lockout and server-side quote totals
- `1b8acc6d` chore: bump laravel/framework to 12.78, fix npm advisories, drop unused tinker and sail
- `docs: security audit report before going live` (ce rapport)

Vérifications lancées sur le worktree (pile Docker, tests ciblés) : 351 tests verts (`tests/Arch`, `tests/Unit`, `tests/Feature/Auth`, `Core/TenantStorageTest`, `ErrorPagesTest`, `HealthTest`, `Crm/Partners`), plus 134 tests verts (`RateLimitersTest`, `UsersTest`, `AuditTest`, `TwoFactorTest`, `SecurityHeadersTest`, `Crm/Quotes/QuotesTest`). phpstan sur toute l'application : aucune erreur. pint : propre. Front : `npm run types`, `npm run lint`, `npm run build` passent avec le nouveau `package-lock.json`. La suite complète reste le travail de la CI.

## Détail par point

### 1. Authentification et mots de passe — déjà en place

- Hachage **Argon2id** imposé, non configurable : `tms/config/hashing.php:19`.
- **12 caractères au moins** et refus des mots de passe connus des fuites (`uncompromised`) pour toutes les règles (activation, réinitialisation, changement) : `tms/app/Providers/AppServiceProvider.php:25`, appliqué par `NewPasswordController.php:40`, `Settings/PasswordController.php:35`, `Core/Users/ActivationController.php:39`.
- **2FA obligatoire** pour les rôles qui l'exigent (administrateur, direction) ou pour tout l'organisme (`security.force_2fa`) : `tms/app/Modules/Core/Users/TwoFactorAuthenticator.php:41`, `Core/Access/RoleModel.php:91`. Le middleware `EnsureTwoFactorEnrolled` est posé sur **toutes** les routes web (`tms/bootstrap/app.php`, ajout du groupe `web`), avec une courte liste d'exceptions (inscription 2FA, défi, déconnexion).
- Preuves : `tests/Feature/Core/TwoFactorTest.php:31` (administrateur forcé), `:33` (direction forcée), `:43` (toutes les routes), `:129` (2FA obligatoire impossible à désactiver), `:144` (secret jamais sérialisé).

### 2. Clés API et secrets — déjà en place

- Props Inertia partagées (`tms/app/Http/Middleware/HandleInertiaRequests.php`, méthode `share`) : nom, e-mail, rôle, liste des **noms** de droits, compteurs. Aucun secret, aucun jeton.
- Une seule variable `VITE_*` : `VITE_APP_NAME` (`tms/.env.example:87`, `resources/js/app.tsx:25`).
- Le bundle construit (`public/build`, ignoré par git : `tms/.gitignore:15`) a été fouillé (clés Anthropic, `base64:` d'`APP_KEY`, AWS, GitHub, clés privées, `client_secret`) : rien.
- Les secrets des connecteurs sont chiffrés en base (règle 4 du projet) et ne repartent jamais vers le navigateur.

### 3. Isolation des données — déjà en place, un contournement corrigé

- Rôle applicatif `tms_app` **NOBYPASSRLS**, non propriétaire : `tms/docker/postgres/init.sql:4`. Seules les migrations passent par `tms_owner`.
- Test d'architecture : toute table métier a `tenant_id` non nul et une politique RLS, sans politique permissive en trop ni vue matérialisée : `tests/Arch/TenancyArchTest.php:26` et suivants.
- Aucun `withoutGlobalScope` qui retirerait le tenant (seuls `SoftDeletingScope` et une vérification d'unicité de préfixe de clé API, filtrée par RLS de toute façon).
- Routes `admin/*` : **toutes** portent un middleware `can:` (inventaire de `php artisan route:list`, 0 exception).
- 34 `Route::bind` qui filtrent sur le périmètre de consultation et renvoient 404 (exemple : `tms/app/Modules/Marches/MarchesServiceProvider.php:141`).
- Routes publiques (sans compte) : toutes par jeton aléatoire, limitées en débit (émargement, livrets, questionnaires, signature, test de positionnement, pièce d'identité, flux iCal), ou par clé d'API (`api/v1/*`). Horizon : opérateurs de plateforme actifs avec 2FA seulement (`tms/app/Providers/HorizonServiceProvider.php:32`).
- **Contournement trouvé et corrigé** : la route `storage/{path}` (voir point 10).
- Limite de l'audit : chaque contrôleur n'a pas été relu un par un ; la preuve repose sur les tests d'architecture, l'inventaire des routes et les tests de périmètre déjà présents dans chaque module.

### 4. HTTPS forcé — déjà en place

- Caddy obtient le certificat et redirige HTTP vers HTTPS d'office (`tms/docker/caddy/Caddyfile`, bloc `{$TMS_DOMAIN}`).
- Seule l'adresse de Caddy est un proxy de confiance (`X-Forwarded-Proto`) : `tms/bootstrap/app.php` (`trustProxies`), `tms/compose.prod.yaml:28`. Un en-tête forgé par une autre adresse est ignoré : `tests/Feature/Core/SecurityHeadersTest.php:50`.
- **HSTS** un an avec sous-domaines sur toute réponse HTTPS : `tms/app/Modules/Core/Security/SecurityHeaders.php:33`, test `SecurityHeadersTest.php:30`.
- `APP_URL` en `https://` et `SESSION_SECURE_COOKIE=true` écrits par l'installateur : `tms/ops/install/install.sh:327-328`, et imposés par `compose.prod.yaml:39` et l'image (`docker/app.Dockerfile:94`).
- `URL::forceScheme` global n'est pas utilisé : il n'est pas nécessaire, le schéma vient du proxy de confiance et d'`APP_URL`.

### 5. Validation serveur — déjà en place

- Chaque écriture passe par une `FormRequest` (exemple : `tms/app/Modules/Crm/Quotes/QuoteRequest.php:138`) ou par le validateur du service métier appelé par le contrôleur (exemples : `Marches/Tenders/TenderWriter.php:48`, `Sessions/Sessions/SessionWriter.php:75`, `Questionnaires/Templates/SurveyTemplates.php:35`). Les contrôleurs qui transmettent `$request->all()` le font à un service qui valide d'abord.
- Aucun modèle avec `$guarded = []`, aucun `Model::unguard()`.

### 6. XSS et CSP — déjà en place

- `dangerouslySetInnerHTML` : 7 usages, aucun sur une saisie. QR codes en SVG générés par le serveur (bacon-qr-code), libellés de pagination fixes (`pages/admin/audit/index.tsx:268`), guide rendu depuis du Markdown avec le HTML **échappé** et les liens dangereux refusés (`tms/app/Modules/Core/Guide/GuideRenderer.php:36`).
- `{!! !!}` dans Blade : e-mails en texte brut (`mail/plain-text.blade.php`), `nl2br(e(...))` (contenu échappé d'abord) et SVG de QR code. Tous les gabarits PDF échappent avec `{{ }}`.
- **CSP** stricte avec nonce par réponse, `object-src 'none'`, `frame-ancestors 'none'`, `form-action 'self'` : `SecurityHeaders.php:23` et suivants ; `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`. Tests : `SecurityHeadersTest.php:6`, `:18`.
- Réserve connue : `style-src-attr 'unsafe-inline'` (attributs `style` posés par React et Radix). Faible risque : il ne permet pas d'exécuter du script.

### 7. Injection SQL — déjà en place

Les 26 appels `orderByRaw`, `selectRaw`, `whereRaw`, `DB::select` qui assemblent du SQL ont été relus :

- tris : colonne et sens pris dans une **liste blanche** (`OpportunityListQuery.php:22` et `:43-44`, `QuoteListQuery.php:24`, `OrganisationListQuery.php:21`, `PersonListQuery.php:21`, `Catalogue/TrainingListQuery.php:16`) ;
- autres : fragments écrits dans le code (noms de table, expressions fixes), valeurs saisies toujours passées en paramètres liés (`?`).

### 8. Limites de tentatives et CSRF — corrigé

Déjà en place :

- connexion : 5 essais par e-mail et adresse (`tms/app/Http/Requests/Auth/LoginRequest.php:97`) ; **preuve ajoutée** : `tests/Feature/Auth/AuthenticationTest.php:44` (blocage au 6e essai, même avec le bon mot de passe) ;
- défi 2FA : 5 par minute (`Core/Users/UsersServiceProvider.php:29`), inscription 2FA : 5 par minute ; test `TwoFactorTest.php` « throttles the challenge » ;
- activation, vérification d'e-mail, pages publiques : limiteurs nommés (`tms/app/Providers/RateLimitServiceProvider.php`) ;
- CSRF : jeton de Laravel sur tout le groupe `web`, sans aucune exception (`validateCsrfTokens` jamais assoupli). L'API externe est hors du groupe web (sans cookie ni session) et s'authentifie par clé.

**Corrigé** : `POST /forgot-password` et `POST /reset-password` n'avaient que l'attente de 60 s **par e-mail** du broker. Un limiteur nommé `password-reset` (6 par minute, par organisme et adresse IP) les couvre désormais : `RateLimitServiceProvider.php:34`, `routes/auth.php:22` et `:29`. Tests : `tests/Feature/Auth/PasswordResetTest.php:85` et `:97`.

### 9. Cookies de session et liens de réinitialisation — déjà en place

- Cookie `secure` en production (`compose.prod.yaml:39`), `http_only` vrai (`tms/config/session.php:184`), `same_site=lax` (`:201`), durée de vie 480 min (`:33`) plus déconnexion après inactivité réglable par organisme (`tms/app/Modules/Core/Security/EnforceIdleTimeout.php`).
- Liens de réinitialisation : expiration **60 min** (`tms/config/auth.php:101`), usage **unique** (le broker efface le jeton), et toutes les sessions et le jeton « se souvenir de moi » sont révoqués après la réinitialisation. **Preuves ajoutées** : `PasswordResetTest.php:113` (usage unique), `:134` (lien de plus de 60 min refusé) ; existant : « revokes every session… ».
- Option non activée : `SESSION_ENCRYPT=false`. Les sessions sont en base PostgreSQL, sans secret dedans ; l'activer ne serait qu'une défense de plus.

### 10. Envois de fichiers — corrigé

Tous les points d'envoi ont été relus : logos et signature de société, logos partenaires, pièces jointes CRM, import CSV/Excel, copie signée du devis, plaquettes, assistant PDF du catalogue, import PDF de test en ligne, feuilles et preuves d'émargement scannées, pièces de candidature et champs personnalisés « fichier », dépôt du test de positionnement, photo de pièce d'identité, modèles de livret (PDF et logos), preuves Qualiopi, documents d'appel d'offres. Chacun :

- borne la taille (`max:` ou `getSize()`), de 1 Mo pour un logo de livret à 20 Mo ;
- vérifie le **contenu** réel et pas seulement l'extension : `finfo` (exemples : `Core/Companies/CompanyBranding.php:48`, `Catalogue/Brochures/BrochureFile.php:64`, `Sessions/Attendance/AttendanceScans.php:82`), en-tête `%PDF-` ou `getimagesizefromstring` (`Sessions/Booklets/Templates/BookletTemplates.php`), ou la règle `mimes` de Laravel, qui devine le type d'après le contenu (`Marches/Tenders/TenderWriter.php:175`) ;
- range le fichier sous un nom aléatoire dans `storage/app/private/tenants/<organisme>/…` via `TenantStorage` (jamais dans `public/`), et le sert en pièce jointe avec `nosniff`. Caddy n'exécute PHP que depuis `public/` : un fichier envoyé ne peut pas s'exécuter.

**Corrigé** : le disque `local` avait `'serve' => true` (réglage par défaut de Laravel 12), d'où les routes `GET` et `PUT /storage/{path}` sans authentification, protégées seulement par une signature d'URL. Désactivé : `tms/config/filesystems.php:38`. Test : `tests/Feature/Core/TenantStorageTest.php:36`.

### 11. Administration et montants — déjà en place

- Pages d'administration : droit (`can:`) sur chaque route `admin/*`, et 2FA obligatoire pour les rôles qui y ont accès (point 1).
- Devis : les totaux de ligne et du devis sont recalculés au centime par `QuoteTotals` (`Crm/Quotes/QuoteWriter.php:182` et `:213`) ; les totaux envoyés par le navigateur ne sont pas dans les règles de `QuoteRequest`, donc jamais lus. **Preuve ajoutée** : `tests/Feature/Crm/Quotes/QuotesTest.php:154` (totaux falsifiés ignorés). Le prix unitaire reste une saisie métier du commercial, validée.
- Factures : montants issus des devis ou des plans de facturation, recalculés par `Finance/Invoices/InvoiceTotals.php`, journal chaîné infalsifiable (`tests/Feature/Finance/InvoiceIntegrityTest.php:67`).
- Partenaires : marge calculée par le serveur (`Crm/Partners/PartnerMargin.php:36`).

### 12. Mode debug en production — déjà en place

- `APP_DEBUG=false` et `APP_ENV=production` : image (`tms/docker/app.Dockerfile:91-92`), `compose.prod.yaml:12-13`, installateur (`ops/install/install.sh:325-326`). `APP_DEBUG=true` n'existe que dans `.env.example`, réservé au poste de développement.
- Pages d'erreur en français, sans message technique : `tests/Feature/Core/ErrorPagesTest.php:7`.
- Ni Telescope, ni Debugbar, ni Ignition dans `composer.json`. Horizon est réservé aux opérateurs avec 2FA (point 3).

### 13. Paquets vulnérables — corrigé

- `composer audit` : `laravel/framework` 12.76.0 était touché par GHSA-4829-mfp9-g3rr (injection d'opérateur dans `whereRelation`/`wherePivot`/`whereNot` à deux arguments). L'exclusion de `composer.json` disait « corrigé en 13.x seulement », c'était faux : corrigé en 12.77.0. **Monté en 12.78.0** et exclusion retirée. `composer audit` ne signale plus aucune faille non justifiée.
- `npm audit` : 11 failles (1 critique `cross-spawn`, 1 haute `brace-expansion`, 9 moyennes dont `axios`, embarqué dans le bundle par `@inertiajs/core`). **Toutes corrigées** par `npm audit fix` sans changement de version majeure ; `npm audit` : 0 faille.
- Dépendances inutilisées, vérifiées par grep dans tout le dépôt avant retrait : `laravel/tinker` (console interactive, inutile et risquée sur un serveur) et `laravel/sail` (le projet a sa propre pile Docker). **Retirées.**
- Restent signalés comme abandonnés : `dragon-code/contracts` et `dragon-code/support`, tirés par `laravel-lang/common` (développement seulement, absent de l'image de production). Aucune faille connue.

### 14. Secrets dans l'historique git — rien à régénérer

- **gitleaks** (image officielle `ghcr.io/gitleaks/gitleaks`) sur toutes les branches et tous les commits (1 973 commits, 26 Mo) : 10 alertes, **toutes des valeurs de test fictives** :

| Fichier | Commit | Type | Verdict |
|---------|--------|------|---------|
| `tms/tests/Feature/Connectors/AiConnectorTest.php:106` | `04ebd7ca` | en-tête `x-api-key` | faux positif : `sk-test-0123456789abcdef`, valeur inventée |
| `tms/tests/Feature/Core/AuditTest.php` (4 lignes) | `d999d228`, `96409775` | mot de passe | faux positif : mots de passe de test |
| `tms/tests/Feature/Core/UsersTest.php:18-19` | `086f5ab3` | mot de passe | faux positif : `PASSWORD_A`/`PASSWORD_B` de test |
| `tms/tests/Feature/Core/TwoFactorTest.php:10` | `29e3c124` | mot de passe | faux positif : constante de test |
| `docs/superpowers/plans/2026-11-11-lot1a-socle.md:309-310` | `aae54ada` | mot de passe | faux positif : exemple de plan |

- Recherches complémentaires dans `git log -p --all` : aucun fichier `.env` réel jamais commité (seulement `.env.example` et `.env.prod.example`, sans valeur secrète : `MAIL_PASSWORD=null`, `REDIS_PASSWORD=null`) ; aucune clé `sk-ant-`, AWS, GitHub ou Slack ; les « clés privées » trouvées sont des leurres des tests bats (`cle-privee-bats…`).
- L'historique n'a pas été réécrit.

## Ce que vous devez faire vous-même

1. **Aucune clé à régénérer** : l'historique ne contient aucun secret réel.
2. **Avant la mise en ligne, sur le serveur** :
   - installer avec `ops/install/install.sh` (il écrit `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, `SESSION_SECURE_COOKIE=true` et génère tous les mots de passe) ; ne jamais copier le `.env` du poste de développement ;
   - mode `TMS_TLS=acme` : le nom de domaine doit pointer vers le serveur, ports 80 et 443 ouverts (Caddy en a besoin pour le certificat et la redirection HTTPS) ;
   - garder `TMS_CADDY_IP` égal à l'adresse réelle de Caddy (valeur par défaut correcte) : sinon HSTS et l'adresse IP des limites de tentatives ne fonctionnent plus ;
   - pare-feu : n'exposer que 80 et 443 (PostgreSQL, Redis et Gotenberg restent sur le réseau Docker interne) ;
   - conserver hors du serveur une copie de `APP_KEY` et de `RESTIC_PASSWORD` (sans eux, données chiffrées et sauvegardes illisibles).
3. **Activer la 2FA** sur votre propre compte administrateur dès la première connexion (elle est de toute façon exigée).
4. **Après fusion de cette branche** : sur le poste de développement, lancer `composer install` et `npm ci` dans `tms/` (Laravel 12.78, tinker et sail retirés, `package-lock.json` mis à jour).
5. **Facultatif** : activer `SESSION_ENCRYPT=true` ; demander l'inscription du domaine à la liste HSTS preload une fois HTTPS stable.
