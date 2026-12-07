# Octopus-ERP — guide pour Claude

Octopus-ERP (anciennement « TMS sur mesure ») : TMS (Training Management System) multi-organismes pour organismes de formation, inspiré de Formdev. Premier client : CAP FORMATION (SCOP). Produit destiné à être vendu à d'autres organismes.

## Documents de référence

- Spécifications sources : `Cdc/Cartographie projet – TMS sur mesure.md` (périmètre TMS complet) et `Cdc/cdc-activité-commercial.md` (gestion commerciale détaillée).
- Conception validée : `docs/superpowers/specs/2026-11-11-tms-design.md` — **autorité** en cas de doute.
- Plans d'implémentation : `docs/superpowers/plans/` (un plan par incrément : 1a socle, 1b fiches/import, 1c pipeline, 1d devis, 1e pilotage). Documentation d'exploitation et utilisateur : `tms/docs/` (`install`, `admin`, `crm`, `sessions`, `connectors`, `data-dictionary`, `release`).

## Interface et design system

Pour toute UI (pages, composants, PDF, e-mails HTML), suivre le design system : `DESIGN.md` (chargé automatiquement par `tms/resources/js/CLAUDE.md` et `tms/resources/views/CLAUDE.md`) (couleurs, typographie, espacements, rayons, composants). Tokens Tailwind et composants shadcn existants d'abord ; aucune couleur ni valeur en dur hors des tokens.

## Skills du projet

Dans `.claude/skills/` (chargés par toutes les sessions sur ce dépôt) :

- `tms-release` : publier une PR en version (VERSION, CHANGELOG, fusion si vert, tag, suivi de la release) ;
- `tms-worktree-tests` : Pest, pint et phpstan sur un worktree par la pile Docker ;
- `tms-new-table` : liste d'une nouvelle table métier (tenant, RLS, migration, référentiels, audit, dictionnaire) ;
- `tms-query-budget` : test de requêtes bornées puis lecture en lot (N+1) ;
- `ponytail` : la plus petite modification complète.

Plugin du projet (`.claude/settings.json`) : `claude-mem` (mémoire entre sessions).

## Stack

Laravel 12 (PHP 8.4) + Inertia + React 19 / TypeScript + Tailwind/shadcn ; PostgreSQL 17 ; Redis + Horizon ; Gotenberg (PDF) ; Caddy ; Docker Compose. Tests : Pest, Playwright, bats. Application dans `tms/`, CI à la racine (`.github/workflows/`).

Nom affiché : **Octopus-ERP** (`APP_NAME`). Les identifiants techniques gardent `tms` (dossier `tms/`, `/opt/tms`, unités `tms-*`, rôles et bases PostgreSQL, commandes `tms:`, `config('tms.*')`, préfixes Redis/Horizon/cache/cookie de session figés dans `config/`) : ne jamais les renommer, un serveur installé en dépend.

Code métier par module : `tms/app/Modules/<Module>/` (`Core/…`, `Connectors/…`, puis `Crm`, `Sessions`, `Finance`, `Qualite`…). Un module ne lit pas les tables d'un autre : services publics ou évènements.

## Commandes (depuis `tms/`)

Moteur Docker local : Colima (`colima start` si `docker info` échoue).

```bash
docker compose up -d                                          # démarrer la stack
docker compose exec app php artisan test                      # tests (rôle tms_app, base tms_test)
docker compose exec app php artisan test --filter=Nom         # test ciblé
docker compose exec app php artisan test --group=slow          # tests de volume (exclus par défaut, lancés à part par la CI)
docker compose exec app php artisan migrate --database=pgsql_owner   # migrations : TOUJOURS via pgsql_owner
docker compose exec app vendor/bin/pint                       # formatage PHP
docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G   # analyse statique
docker compose run --rm vite sh -c "npm run lint && npm run types && npm run build"
npm ci && npm run e2e                                          # Playwright (hôte, pile dédiée port 8081, node_modules de l'hôte) : voir tms/docs/install.md
shellcheck -x ops/*.sh ops/install/*.sh ops/release/*.sh && bats ops/tests   # scripts d'exploitation
```

Scripts d'exploitation (installation, mise à jour, sauvegarde, publication) : `tms/ops/` (tests bats : `tms/ops/tests/`) ; publication : `.github/workflows/release.yml`.

Installation dev complète : `tms/docs/install.md`. App : http://localhost:8080, santé : `/health`.

## Règles à ne jamais enfreindre

1. **Isolation multi-organismes** : toute table métier a `tenant_id uuid not null`, le trait `BelongsToTenant` et une politique RLS (`Rls::enable`). Le test d'architecture échoue sinon. L'application se connecte en `tms_app` (non propriétaire, `NOBYPASSRLS`) ; seules les migrations utilisent `tms_owner`. Les jobs en file portent le tenant (`TenantAwareJob`).
2. **Aucun secret** ni mot de passe par défaut dans le dépôt ; `.env` est généré (installateur) et ignoré par git.
3. **Français** pour toute l'interface et les messages utilisateur ; formats français (dates, montants, CSV `;`).
4. **Sécurité** : cible OWASP ASVS niveau 2 ; mots de passe Argon2id ≥ 12 caractères ; 2FA obligatoire pour admin et direction ; journal d'audit append-only ; secrets des connecteurs chiffrés.
5. **Connecteurs** : tout logiciel externe (Formevol, Sage, SoWeSign, Outlook…) passe par un adaptateur isolé dans `app/Modules/Connectors`, jamais codé en dur dans le métier.
6. **TDD** : test d'abord, puis code ; tests verts avant chaque commit.
7. Listes métier (DAS, étapes, origines…) = **référentiels paramétrables par organisme**, jamais des constantes en dur. Un module stocke l'**id** de la valeur (clé étrangère vers `reference_items`), jamais son code, et déclare la colonne avec `ReferenceUsage::register(...)` (une valeur utilisée ne se supprime pas).
8. **Cache** : toute clé contenant des données d'un organisme est préfixée par l'id du tenant.
9. **Files d'attente** : jobs et notifications reçoivent le tenant automatiquement par leur charge utile ; ne jamais appeler `TenantContext::set` de façon globale dans un worker.
10. Tout nouveau modèle sur une table métier utilise `BelongsToTenant`.

## Principes transverses (détail dans les notes de chaque module)

- **Notes par module** : chaque `tms/app/Modules/<Module>/CLAUDE.md` (et `tms/ops/CLAUDE.md`) décrit les points d'architecture du module ; Claude Code le charge quand il lit un fichier de ce dossier. Toute nouvelle note d'architecture va dans le fichier du module, pas ici.
- **Frontières** : un module n'atteint un autre que par ses services publics (`Crm\Public\*`, `Sessions\Public\*`, `Catalogue\Trainings`…) ou des registres déclarés dans `boot()` ; jamais ses tables (`ModuleBoundariesArchTest`). Crm, Catalogue, Core et Connectors n'importent pas les modules qui s'y déclarent.
- **Droits** : tout passe par un droit et son **périmètre** (`own`, `das`, `all` ; `Core\Access\Scopes`) ; aucun test sur un nom de rôle. Les `Route::bind` renvoient 404 hors périmètre de consultation.
- **Montants** en centimes entiers (`brick/math`, jamais de float) ; **jours de Paris** pour toute date métier ; PostgreSQL suit `APP_TIMEZONE`.
- **Hors requête** : `ForEachTenant::run()` pour le planifié ; `TenantStorage` pour tout fichier ; `TenantAwareJob` pour les jobs.
- **Erreurs affichées** : `UserFacingHttpException` (message français) ou erreur de validation.
- **Données personnelles** : jamais en clair dans `audit_logs` (`$auditPersonal`) ni dans les logs ; chaque module branche son anonymisation et son export RGPD (`Crm\Public\FicheLinks`).
- **RLS** : pas d'index d'expression sur une table RLS sans `EXPLAIN` avec `tms_app` (colonnes générées stockées comparées par `=`).
- **PDF** : `Core\Documents\PdfRenderer` (Gotenberg) seulement ; une pièce figée se sert toujours depuis son archive vérifiée par sha256.

## Conventions

- Identifiants UUID v7 ; suppression logique sur les fiches métier.
- Commits en anglais, style conventionnel (`feat:`, `fix:`, `chore:`, `test:`), petits et fréquents.
- Branche de travail par incrément (ex. `lot1a-socle`) ; ne jamais committer directement sur `main`.
- Migrations : numéroter toute nouvelle migration **après la dernière existante** (`ls tms/database/migrations | tail -1` ; les fichiers sont datés en 2027), jamais avec la date du jour : sinon elle passerait avant des migrations déjà jouées.
