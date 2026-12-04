---
name: tms-release
description: Publish a TMS version from a pull request (VERSION, CHANGELOG, demo doc, merge when green, tag, watch the release). Use when asked « publie la PR N en X.Y.Z » or to release, tag or publish a version.
---

# Publier une version du TMS

Une version = un tag `vX.Y.Z` sur `main` égal à `tms/VERSION`. Le workflow `.github/workflows/release.yml` construit la release (5 fichiers attendus).

Ne publier que sur demande explicite de l'utilisateur (PR et numéro de version nommés).

## 1. Commit de version sur la branche de la PR

Dans un worktree de la branche de la PR (si la branche est déjà prise par un autre worktree : `git worktree add --detach <dir> origin/<branche>` puis `git push origin HEAD:<branche>`) :

- `tms/VERSION` : `X.Y.Z` ;
- `tms/CHANGELOG.md` : insérer `## [X.Y.Z] - AAAA-MM-JJ` juste sous `## [Non publié]` (les entrées de la PR passent dans la version) ;
- `docs/demo-30-novembre.md` : la ligne « Version à installer » passe à `**vX.Y.Z**`.

Commit `chore: release X.Y.Z`, push.

## 2. Fusion et tag

Le push relance la CI (≈ 40 min). Lancer en arrière-plan, depuis la racine du dépôt :

```bash
bash .claude/skills/tms-release/release-after.sh <pr> <X.Y.Z>
```

`merge-if-green.sh` attend tous les checks (lus en JSON : les noms comme « php (1) » contiennent un espace) et ne fusionne que si tout est vert, sur le commit de tête vu au départ (`--match-head-commit`) ; `release-after.sh` vérifie que `main` porte la version, pousse le tag et suit le workflow de release.

L'accès à api.github.com coupe parfois : envelopper l'appel dans une boucle de reprise (`until gh api rate_limit >/dev/null 2>&1; do sleep 10; done`) et, si le tag existe déjà (`git ls-remote --tags origin vX.Y.Z`), reprendre seulement le suivi du run.

## 3. Vérifier avant d'annoncer

```bash
gh release view vX.Y.Z --json isDraft,assets -q '"draft=\(.isDraft) assets=\(.assets|length)"'
gh release list --limit 2
```

Attendu : `draft=false assets=5`, `vX.Y.Z` marquée `Latest`. Rappeler ensuite la mise à jour du serveur : `sudo /opt/tms/ops/update.sh`.

## Échecs fréquents

- `audit` rouge : nouvelle alerte d'une dépendance. `composer update <paquets> --with-dependencies --no-install --no-scripts` dans un conteneur monté sur le worktree (jamais sur le `vendor` du checkout principal), puis `composer audit --locked`.
- `php` rouge sur `pint --test` : passer pint sur les fichiers listés (voir le skill `tms-worktree-tests`).
- Conflit de CHANGELOG avec `main` : fusionner `origin/main`, garder les deux entrées sous `[Non publié]`, sans relancer de CI pour rien d'autre.
