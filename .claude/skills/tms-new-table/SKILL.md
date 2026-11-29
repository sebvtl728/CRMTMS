---
name: tms-new-table
description: Checklist for adding a business table, model or column to the TMS (tenant_id, RLS, BelongsToTenant, owner migration, reference items, audit, data dictionary). Use before writing any migration or new Eloquent model in tms/.
---

# Nouvelle table métier : la liste

`CLAUDE.md` fait autorité ; cette liste rappelle ce qu'un oubli fait échouer (tests d'architecture, CI) ou fuiter.

## Migration

- Numéroter **après la dernière migration existante** (`ls tms/database/migrations | tail -1`) : les fichiers sont datés dans le futur (2027), un `make:migration` daté d'aujourd'hui passerait avant des tables dont il dépend.
- `uuid('id')->primary()` (UUID v7 côté modèle), `uuid('tenant_id')` **non nul**, clés étrangères en `uuid`.
- `Rls::enable('<table>')` dans la migration (RLS activée et forcée). `RlsAudit` / `TenancyArchTest` échouent sinon.
- Fiche métier : suppression logique (`softDeletes`).
- Index d'expression (`lower()`, `unaccent()`, jsonb `@>`) : inutilisables sous FORCE RLS ; préférer une colonne générée stockée comparée par `=` et vérifier le plan avec `EXPLAIN` sous le rôle `tms_app`.
- Une liste métier (types, étapes, motifs) = référentiel par organisme : stocker l'**id** (clé étrangère vers `reference_items`) et déclarer la colonne avec `ReferenceUsage::register(...)`, jamais un code en dur.
- Lancer : `docker compose exec app php artisan migrate --database=pgsql_owner` (jamais avec le rôle de l'application).

## Modèle

- Trait `BelongsToTenant` ; alias polymorphe `MorphAliases::register()` si la table est cible d'une relation polymorphe (`enforceMorphMap` lève une exception sinon).
- `Auditable` si la table est journalisée ; toute valeur personnelle dans `$auditPersonal` (jamais en clair dans `audit_logs` ni dans les logs).
- Les montants : centimes entiers, `brick/math`, jamais de float.

## Frontières

- Un module ne nomme pas les tables d'un autre (`ModuleBoundariesArchTest`) : service public (`Public\*`) ou registre. Attention aux clés de props qui ressemblent à un nom de table (`people`, `trainings`, `activities`) : le test les lit comme tels.
- Données personnelles : prévoir l'anonymisation et l'export RGPD par le registre du module (`FicheLinks`…).

## Fichiers à toucher

- `tms/docs/data-dictionary.md` (table, colonnes, sens).
- `tms/CHANGELOG.md` sous `[Non publié]`.
- Tests : un test Pest de la fonction ; `tests/Arch` verts (`php artisan test tests/Arch`).
