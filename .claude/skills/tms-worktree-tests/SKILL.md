---
name: tms-worktree-tests
description: Run Pest, pint and phpstan of the TMS on a git worktree (not the main checkout) through the Docker stack. Use when testing, formatting or analysing code in a worktree under .claude/worktrees/ or any branch checked out outside the main checkout.
---

# Tests, pint et phpstan sur un worktree

La pile Docker (`tms/compose.yaml`) monte le checkout principal `tms/` sur `/var/www/html`. Un worktree n'a ni `vendor/` ni `.env` : on le monte à la place du code, avec le `vendor` et le `.env` du checkout principal.

Règles :

- Le worktree doit être **sous le dossier personnel** (par exemple `.claude/worktrees/<nom>`) : Colima ne partage pas `/private/tmp`, et le conteneur ne voit alors pas `artisan`.
- **Jamais deux suites Pest en même temps** : la base `tms_test` est partagée avec les autres sessions. Lancer des tests ciblés (`--filter`, un dossier de tests) ; la suite complète est le travail de la CI.
- Ne jamais lancer `composer install|update` avec le `vendor` du checkout principal monté en écriture : c'est celui de l'application de dev.

## Pest

Depuis `tms/` du checkout principal (`W` = chemin absolu du `tms/` du worktree) :

```bash
docker compose run --rm --no-deps -T \
  -v "$W":/var/www/html \
  -v "$PWD/vendor":/var/www/html/vendor \
  -v "$PWD/.env":/var/www/html/.env:ro \
  app php artisan test --filter=NomDuTest
```

Un test de page Inertia a besoin du manifeste Vite : copier une fois `public/build` du checkout principal dans le worktree (`cp -R public/build "$W/public/"`, ignoré par git).

## pint

```bash
docker compose run --rm --no-deps -T -v "$W":/wt -w /wt --entrypoint "" app \
  sh -c "/var/www/html/vendor/bin/pint --config=/wt/pint.json <fichiers>"
```

## phpstan

Le monter comme pour Pest (le `phpstan.neon` du worktree charge `vendor/larastan`) :

```bash
docker compose run --rm --no-deps -T -v "$W":/var/www/html -v "$PWD/vendor":/var/www/html/vendor \
  -v "$PWD/.env":/var/www/html/.env:ro app vendor/bin/phpstan analyse --memory-limit=1G <fichiers>
```

Sous zsh, une liste de fichiers dans une variable ne se découpe pas : écrire les fichiers en clair ou utiliser `${=FICHIERS}`.

## Front

`docker compose run --rm vite sh -c "npm run lint && npm run types && npm run build"` travaille sur le checkout principal ; pour un worktree, monter son `tms/` de la même façon (le volume `node-modules` reste celui de la pile).
