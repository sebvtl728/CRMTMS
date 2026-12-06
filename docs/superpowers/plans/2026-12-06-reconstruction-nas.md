# Reconstruire un serveur perdu depuis le NAS : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** une commande guidée (`install.sh --depuis-nas` sur une machine neuve, `sudo /opt/tms/ops/nas-restore.sh` sur un serveur installé) remet une sauvegarde du NAS sur ce serveur. Après un « Oui », elle relance la copie de chaque nuit vers le même dossier du NAS. Après un « Non », c'est un exercice : rien n'est écrit sur le NAS et aucun e-mail ne part.

**Architecture:**
- Les fonctions NAS de `nas-setup.sh` passent dans `ops/nas-lib.sh`, sourcée par `nas-setup.sh` et par le nouveau `nas-restore.sh`.
- La fin de l'import (migrations, organisme par défaut, redémarrage, `/health`, comptes) quitte `import.sh` pour un script commun `ops/after-restore.sh`.
- `restore.sh` apprend à lire un dépôt `sftp:` et à laisser des services arrêtés.
- `backup.sh` apprend à ne pas copier vers le NAS le temps d'un appel.
- `nas-restore.sh` enchaîne les étapes :
  1. questions ;
  2. connexion au NAS ;
  3. mot de passe des sauvegardes ;
  4. liste des sauvegardes et choix ;
  5. contrôles ;
  6. reprise du mot de passe (« Oui ») ;
  7. sauvegarde de sécurité ;
  8. `restore.sh` ;
  9. `after-restore.sh` ;
  10. fin « Oui » ou « Non ».

**Tech Stack:** bash, restic 0.18 (image `restic/restic:0.18.0` par `restic_run`), openssh-client, Docker Compose, bats, shellcheck.

**Spec:** `docs/superpowers/specs/2026-12-06-reconstruction-nas-design.md`

## Global Constraints

- Messages à l'écran en français, sans jargon ; commentaires de code en anglais (comme les autres scripts `ops/`).
- Aucun mot de passe (NAS, sauvegardes) en argument d'une commande, dans un journal, ni affiché. Le mot de passe du NAS n'est lu que par l'invite de `ssh`. Le mot de passe des sauvegardes est saisi par `read_password`, ou fourni par `TMS_NAS_RESTIC_PASSWORD` (environnement seulement). Il n'atteint restic que par la variable `RESTIC_PASSWORD` (nom passé par `-e`) ou par un fichier 600 monté en lecture seule et effacé à la sortie.
- Toute lecture du NAS passe par `restic_nas_run` : clé et empreintes montées en lecture seule, `StrictHostKeyChecking=yes`, `BatchMode=yes`, et `--no-lock`.
- En exercice (« Non ») : aucune écriture sur le NAS ; `worker` et `scheduler` jamais démarrés par ces scripts, et `docker update --restart=no` sur eux à la fin.
- La sauvegarde de sécurité `pre-import` se fait toujours avec `TMS_BACKUP_NO_REMOTE=1`.
- Valeurs par défaut des questions : port `22`, utilisateur `tms-backup`, dossier `tms-backups`. Clé `${TMS_SSH_DIR:-/root/.ssh}/tms_nas`, empreintes `tms_nas_known_hosts` (600). Au plus 20 sauvegardes listées, la plus récente en premier, choix par défaut `1`.
- `nas-setup.sh` garde son comportement : ses tests passent. Seule ligne changée dans `nas-setup.bats` : la copie de `nas-lib.sh` dans `setup`.
- `import.sh` garde son comportement : les tests `move.bats` passent, avec les mêmes messages et le même récapitulatif.
- `shellcheck -x ops/*.sh ops/install/*.sh ops/release/*.sh` propre ; `bats ops/tests` vert. Les tests à pile Docker (`backup.bats`, `move.bats`, `install.bats`) se lancent depuis `tms/` avec Colima.

## Review Focus

1. **Mauvais mot de passe des sauvegardes.**
   - Message « Mot de passe des sauvegardes incorrect », deux nouveaux essais au clavier.
   - Avec `TMS_NAS_RESTIC_PASSWORD`, un seul essai puis abandon.
   - Rien n'est modifié, pas même `.env`.
2. **Dossier du NAS sans sauvegarde** (dépôt absent, restic code 10, ou aucun snapshot `--host tms`) : message clair qui nomme le dossier, rien n'est modifié.
3. **Sauvegarde plus récente que la version installée** : refus avec la commande de mise à jour (`ops/update.sh --version X`), rien n'est modifié.
4. **Relance après un « Oui » à moitié fait** :
   - le dépôt local est déjà ouvert par l'ancien mot de passe : l'étape de reprise du mot de passe est sautée ;
   - `.env` a déjà `RESTIC_REMOTE_*` : la sauvegarde de sécurité ne copie pas vers le NAS.
5. **« Non » sur un serveur qui copie déjà vers le NAS** : refus avant toute connexion.

Chaque point a son test dans la tâche 5.

---

### Task 1: Briques communes de `lib.sh` et `backup.sh` sans copie

**Files:**
- Modify: `tms/ops/lib.sh` (`restic_remote_copy` réutilise la constante ; nouvelles fonctions `restic_nas_run` et `compose_up_except`)
- Modify: `tms/ops/backup.sh` (`TMS_BACKUP_NO_REMOTE`)
- Test: `tms/ops/tests/lib.bats`, `tms/ops/tests/backup.bats`

**Interfaces:**
- Produces:
  - `TMS_SFTP_ARGS` (constante de lib.sh) = `sftp.args=-i /run/tms/ssh_key -o IdentitiesOnly=yes -o UserKnownHostsFile=/run/tms/known_hosts -o StrictHostKeyChecking=yes -o BatchMode=yes`. `restic_remote_copy` l'utilise au lieu de sa chaîne en dur.
  - `restic_nas_run <clé> <empreintes> [args docker...] -- <args restic...>` = `restic_run -v <clé>:/run/tms/ssh_key:ro -v <empreintes>:/run/tms/known_hosts:ro [args docker] -- -o "$TMS_SFTP_ARGS" --no-lock <args restic>`. Les arguments docker servent par exemple au montage du dossier d'extraction de `restore.sh`. Le dépôt et le mot de passe sont lus dans `RESTIC_REPOSITORY` / `RESTIC_PASSWORD` de l'appelant ; elle renvoie le code de restic.
  - `compose_up_except "<services séparés par des espaces>"` : liste vide → `compose up -d --wait` ; sinon `compose up -d --wait` des services de `compose config --services` moins ceux de la liste.
  - `backup.sh` : si `TMS_BACKUP_NO_REMOTE=1`, `RESTIC_REMOTE_REPOSITORY` est vidé **après** `load_env`. Il n'y a alors ni copie ni `remote_configured` dans `backup-status.json`.

- [ ] **Step 1: Write the failing tests** (`lib.bats`, docker simulé comme `sftp_stub`)
  - `@test "restic_nas_run: key and known hosts read-only, strict sftp options, no lock"`.
    - Appel : `restic_nas_run "$k" "$kh" -v /tmp/x:/restore -- snapshots --json` avec `RESTIC_REPOSITORY=sftp:u@nas:/f/tms`.
    - Le montage `-v /tmp/x:/restore` est placé avant l'image.
    - Le journal docker contient `-v $k:/run/tms/ssh_key:ro`, `-v $kh:/run/tms/known_hosts:ro` et `--no-cache -o $SFTP_ARGS --no-lock snapshots --json`.
    - Il ne contient pas le mot de passe.
  - `@test "compose_up_except: starts every service but the listed ones"`. Le stub docker répond à `compose ... config --services` par `app worker scheduler caddy postgres redis gotenberg`, une ligne par service. Attendu :
    - `compose_up_except "worker scheduler"` journalise `up -d --wait app caddy postgres redis gotenberg` ;
    - `compose_up_except ""` journalise `up -d --wait` sans nom de service.
  - Tests sftp existants de `restic_remote_copy` : inchangés, ils doivent rester verts.
  - `backup.bats` : `@test "TMS_BACKUP_NO_REMOTE=1: no copy even when a remote repository is set"`.
    - Pile avec `RESTIC_REMOTE_REPOSITORY=$STACK_DIR/remote` dans `.env` (dépôt local, pas de SSH).
    - `TMS_BACKUP_NO_REMOTE=1 ops/backup.sh --tag pre-import` réussit.
    - Après l'appel, `$STACK_DIR/remote/config` n'existe pas.
    - Sans la variable, `backup.sh` crée `$STACK_DIR/remote/config`.

- [ ] **Step 2: Run to verify they fail**
  Run: `bats ops/tests/lib.bats` (depuis `tms/`)
  Expected: FAIL sur les deux nouveaux tests (`restic_nas_run: command not found`, `compose_up_except: command not found`).

- [ ] **Step 3: Implement**
  - Ajouter `TMS_SFTP_ARGS`, `restic_nas_run` et `compose_up_except` dans `lib.sh` (près de `restic_remote_copy` et de `compose`).
  - `restic_remote_copy` : `opts+=(-o "$TMS_SFTP_ARGS")`.
  - `backup.sh`, juste après son `load_env` : `[[ "${TMS_BACKUP_NO_REMOTE:-}" != 1 ]] || RESTIC_REMOTE_REPOSITORY=""`.

- [ ] **Step 4: Run to verify they pass**
  Run: `bats ops/tests/lib.bats && shellcheck -x ops/*.sh`
  Expected: PASS, aucune remarque.
  Run (pile Docker, en arrière-plan) : `bats --filter 'TMS_BACKUP_NO_REMOTE' ops/tests/backup.bats`
  Expected: PASS.

- [ ] **Step 5: Commit** `feat(ops): shared sftp restic runner, partial compose start, backup without remote copy`

---

### Task 2: `restore.sh` lit un dépôt SFTP et peut laisser des services arrêtés

**Files:**
- Modify: `tms/ops/restore.sh`
- Test: `tms/ops/tests/restore.bats` (nouveau, docker simulé) ; `tms/ops/tests/move.bats` (un test sur pile)

**Interfaces:**
- Consumes: `restic_nas_run`, `compose_up_except` (tâche 1).
- Produces: nouvelles variables d'environnement de `restore.sh` (jamais en argument) :
  - `TMS_RESTORE_SSH_KEY`, `TMS_RESTORE_SSH_KNOWN_HOSTS` : obligatoires et lisibles quand `TMS_RESTORE_REPOSITORY` commence par `sftp:`. Sinon `die` avant tout appel docker :
    - « Dépôt SFTP : clé SSH (TMS_RESTORE_SSH_KEY) manquante ou illisible. » ;
    - « Dépôt SFTP : fichier d'empreintes (TMS_RESTORE_SSH_KNOWN_HOSTS) manquant ou illisible. ».
  - Avec un dépôt `sftp:`, l'extraction passe par `restic_nas_run <clé> <empreintes> -v "$STAGE:/restore" -- restore ...`.
  - `TMS_RESTORE_KEEP_STOPPED` (par ex. `"worker scheduler"`) : le redémarrage final devient `compose_up_except "$TMS_RESTORE_KEEP_STOPPED"`. Vide par défaut, le comportement est alors inchangé.

- [ ] **Step 1: Write the failing tests**
  - `restore.bats` reprend la mise en place de `lib.bats` (docker stub qui journalise, `TMS_ENV_FILE` minimal, `TMS_LOCK_FILE` temporaire).
    - `@test "sftp repository without key or known hosts: French message, nothing run"` : code ≠ 0, message ci-dessus, aucun journal docker.
    - `@test "sftp repository: restore reads the NAS with the strict sftp options and without lock"`.
      - Le stub docker réussit tout, et rien n'est extrait : le script s'arrête sur « ne contient pas db.dump ».
      - L'appel `restore <id>` est journalisé avec `-v <clé>:/run/tms/ssh_key:ro`, `-o $SFTP_ARGS --no-lock` et `--target /restore`.
      - Le mot de passe n'est jamais journalisé.
  - `move.bats` : `@test "restore with TMS_RESTORE_KEEP_STOPPED leaves worker and scheduler stopped"`.
    - Sur la pile de B, sauvegarde par `ops/backup.sh`, puis `TMS_RESTORE_KEEP_STOPPED="worker scheduler" ops/restore.sh <id>`.
    - Ensuite, `compose ps --status running --services` ne contient ni `worker` ni `scheduler`, mais contient `app`.
    - Remettre la pile en route à la fin du test (`compose up -d --wait`).

- [ ] **Step 2: Run to verify they fail** — `bats ops/tests/restore.bats` → FAIL (l'adresse sftp est passée à `restic_run` sans montage ni option).

- [ ] **Step 3: Implement** dans `restore.sh` :
  - validation des variables SSH dans la branche `TMS_RESTORE_REPOSITORY` (puis `unset` des chemins non nécessaire : ils ne sont pas secrets) ;
  - choix du lanceur restic selon `sftp:` ;
  - redémarrage par `compose_up_except`.
  - Le message d'erreur `on_exit` reste valable.
  - Mettre à jour le commentaire d'en-tête (variables d'environnement acceptées).

- [ ] **Step 4: Run to verify they pass**
  - `bats ops/tests/restore.bats ops/tests/lib.bats` → PASS.
  - Pile, en arrière-plan : `bats --filter 'KEEP_STOPPED' ops/tests/move.bats` → PASS.

- [ ] **Step 5: Commit** `feat(ops): restore from an sftp repository and keep chosen services stopped`

---

### Task 3: Fin d'import commune `ops/after-restore.sh`

**Files:**
- Create: `tms/ops/after-restore.sh` (exécutable)
- Modify: `tms/ops/import.sh` (section 3 après `restore.sh` et section 4)
- Modify: `tms/ops/release/files.txt` (ajouter `ops/after-restore.sh` **avant** `release.env` : `import.sh` en dépend, donc le fichier est obligatoire), `tms/ops/install/install.sh` (liste des fichiers vérifiés de `fetch_bundle`, l. ~274), `tms/ops/lib.sh` (`fetch_bundle` si sa liste est séparée ; vérifier ce que compare `release.bats`)
- Test: `tms/ops/tests/move.bats` (existants), `tms/ops/tests/release.bats`

**Interfaces:**
- Produces: `ops/after-restore.sh [--keep-stopped "<services>"]`, lancé après un `restore.sh` réussi.
  - Il enchaîne :
    1. `migrate.sh` ;
    2. organisme par défaut (bloc actuel d'`import.sh`, mot pour mot ; les messages parlent de « l'export », remplacer par « la sauvegarde ») ;
    3. `compose_up_except "<services>"` ;
    4. `cache:clear` (non bloquant) ;
    5. `wait_health 120`.
  - Il imprime ensuite sur **stdout** exactement six lignes :
    ```
      Organismes   : N
      Utilisateurs : N
      Entreprises  : N
      Personnes    : N
      Sessions     : N
      Fichiers     : N
    ```
  - Journal sur stderr. Code ≠ 0 et `die` en français à chaque échec : « Échec des migrations après la restauration. », « L'application ne répond pas après la restauration. », etc.
  - Il prend le verrou s'il n'est pas déjà tenu : `tms_lock 0`, qui ne fait rien si `TMS_LOCK_HELD=1`.
- `import.sh` appelle `"$TMS_OPS_DIR/after-restore.sh"` et capture les six lignes. Il imprime son en-tête (« Import de … terminé (version …). Récapitulatif de contrôle : »), les six lignes, puis ses deux lignes de fin, comme aujourd'hui. Les assertions de `move.bats` (l. 313-319) restent vraies.

- [ ] **Step 1: Tests**
  - `release.bats` : le test de la liste obligatoire attend `ops/after-restore.sh` dans les fichiers exigés. Le lancer → FAIL.
  - Pour `import.sh` lui-même, les tests de `move.bats` sont le filet : refactorisation sans changement de comportement.

- [ ] **Step 2: Run** `bats ops/tests/release.bats` → FAIL sur la liste.

- [ ] **Step 3: Implement**
  - Déplacer le code (`psql_super` va dans `lib.sh`, utilisé par les deux scripts).
  - Ajouter le fichier à `files.txt` avant `release.env` et aux listes de vérification de l'installateur.

- [ ] **Step 4: Run**
  - `bats ops/tests/release.bats` → PASS ; `shellcheck -x ops/*.sh ops/install/*.sh` → propre.
  - Pile, en arrière-plan : `bats ops/tests/move.bats` → PASS sur tous les tests (import, version plus ancienne, retour arrière).

- [ ] **Step 5: Commit** `refactor(ops): share the end of an import in after-restore.sh`

---

### Task 4: `ops/nas-lib.sh` partagée par `nas-setup.sh`

**Files:**
- Create: `tms/ops/nas-lib.sh` (sourcée, non exécutable)
- Modify: `tms/ops/nas-setup.sh` (ne garde que `main`, qui appelle la bibliothèque)
- Modify: `tms/ops/tests/nas-setup.bats` (une ligne : `cp` de `nas-lib.sh` dans `setup`)
- Modify: `tms/ops/release/files.txt` (`ops/nas-lib.sh` après `release.env`, facultatif) ; `tms/ops/tests/release.bats` (liste des facultatifs attendue)

**Interfaces:**
- Produces (dans `nas-lib.sh`, qui suppose `lib.sh` déjà sourcée) :
  - fonctions déplacées telles quelles : `say`, `ask`, `nas_parse_host`, `nas_repository`, `nas_merge_authorized_keys`, `nas_install_key`, `nas_manual_hint`, `nas_cleanup` ;
  - variables `TMS_SSH_DIR`, `NAS_KEY`, `NAS_KNOWN`, `WORK`, `CONTROL`, `MASTER`.
  - `nas_require_tools` : boucle actuelle sur `ssh-keygen ssh-keyscan sftp ssh`.
  - `nas_ask_settings` : les quatre questions et validations actuelles. Résultat dans `NAS_HOST`, `NAS_PORT`, `NAS_USER`, `NAS_FOLDER`.
  - `nas_connect` : de `WORK=$(mktemp …)` + `trap nas_cleanup EXIT` jusqu'au test par clé réussi (création de la clé, relevé et confirmation de l'empreinte, dépôt de la clé, `ls /<dossier>` par la clé). Il quitte en code 1 avec les mêmes messages qu'aujourd'hui. Il laisse les empreintes dans `$WORK/known_hosts`.
  - `nas_save_known_hosts` : `install -m 600 "$WORK/known_hosts" "$NAS_KNOWN"`.
  - `nas_save_settings` : copie `.env.bak-<date>` (600), puis `env_set` des trois variables `RESTIC_REMOTE_*`.
- `nas-setup.sh` : `source lib.sh`, `source nas-lib.sh`, puis `main`, qui enchaîne :
  1. `require_root` ;
  2. `load_env` ;
  3. `nas_require_tools` ;
  4. les messages d'accueil ;
  5. `nas_ask_settings` ;
  6. `nas_connect` ;
  7. `nas_save_known_hosts` ;
  8. `nas_save_settings` ;
  9. la sauvegarde de test actuelle.

  Le mode `NAS_SETUP_SOURCE_ONLY` est gardé.

- [ ] **Step 1: Test** — ajouter `nas-lib.sh` à la liste attendue de `release.bats` (`docs/install.md`, `ops/nas-lib.sh`, `ops/nas-setup.sh`) → FAIL.
- [ ] **Step 2: Run** `bats ops/tests/release.bats` → FAIL.
- [ ] **Step 3: Implement**
  - Déplacer le code sans le réécrire, puis brancher `nas-setup.sh` dessus.
  - Ajouter `files.txt`.
  - Changer la ligne `cp` de `nas-setup.bats`.
- [ ] **Step 4: Run** `bats ops/tests/nas-setup.bats ops/tests/release.bats && shellcheck -x ops/*.sh` → les 17 tests nas-setup passent, release passe, shellcheck propre.
- [ ] **Step 5: Commit** `refactor(ops): move the NAS helpers into nas-lib.sh`

---

### Task 5: `ops/nas-restore.sh`

**Files:**
- Create: `tms/ops/nas-restore.sh` (exécutable)
- Create: `tms/ops/tests/nas-restore.bats`
- Modify: `tms/ops/release/files.txt` (`ops/nas-restore.sh` après `release.env`) ; `tms/ops/tests/release.bats` (liste des facultatifs)

**Interfaces:**
- Consumes:
  - `nas-lib.sh` (tâche 4) ;
  - `restic_nas_run`, `compose_up_except` (tâche 1) ;
  - `restore.sh` avec `TMS_RESTORE_REPOSITORY|PASSWORD|SSH_KEY|SSH_KNOWN_HOSTS|KEEP_STOPPED` (tâche 2) ;
  - `after-restore.sh [--keep-stopped]` (tâche 3) ;
  - `backup.sh --tag pre-import` avec `TMS_BACKUP_NO_REMOTE=1` (tâche 1) ;
  - et de `lib.sh` : `read_password`, `env_get`, `env_set`, `version_lt`, `import_mode_check`, `tms_lock`.
- Produces: `sudo /opt/tms/ops/nas-restore.sh`, sans argument, interactif (stdin).
  - Variables pour l'installateur et les tests : `TMS_NAS_RESTIC_PASSWORD` (environnement seulement) et `TMS_SSH_DIR`.
  - Fonctions testables avec `NAS_RESTORE_SOURCE_ONLY=1` :
    - `snapshot_rows <json de restic snapshots --json>` : imprime une ligne `id|heure ISO|version|étiquette` par sauvegarde, de la plus récente à la plus ancienne, 20 au plus.
      - version : étiquette `version:X`, sinon `inconnue` ;
      - étiquette : première étiquette autre que `tms` et `version:*`, sinon vide.
      - Découpage sans jq : `json="${json//\{\"time\":/$'\n'{\"time\":}"`, puis extraction par ligne.
    - `paris_time <heure ISO>` : `TZ=Europe/Paris date -d <iso> '+%d/%m/%Y à %H:%M'`. Si la date ne se lit pas, la date et l'heure brutes (`AAAA-MM-JJ HH:MM`).

**Déroulé de `main`** (messages exacts entre guillemets) :
1. `require_root`, `nas_require_tools`, `.env` présent.
   - Accueil : « Reconstruction d'Octopus-ERP à partir des sauvegardes du NAS. »
   - Puis : « Préparez l'adresse du NAS, le mot de passe de son utilisateur et le mot de passe des sauvegardes de l'ancien serveur. »
2. `nas_ask_settings`.
3. « Ce serveur remplace-t-il l'ancien ? (o/n) ». Réponse `o…` → `REPLACE=1`, `n…` → `REPLACE=0`, autre → reposée une fois puis abandon.
   - Si `REPLACE=0` et `env_get RESTIC_REMOTE_REPOSITORY` non vide : `die "Ce serveur copie déjà ses sauvegardes sur le NAS : c'est sans doute le serveur en service. Faites l'exercice sur une autre machine."`.
4. `nas_connect`, puis `nas_save_known_hosts`.
   - `REPO=$(nas_repository …)`.
   - Lanceur `nas() { RESTIC_REPOSITORY="$REPO" RESTIC_PASSWORD="$PASS" restic_nas_run "$NAS_KEY" "$NAS_KNOWN" "$@"; }`.
5. Mot de passe des sauvegardes : `TMS_NAS_RESTIC_PASSWORD` (un essai), sinon `read_password "Mot de passe des sauvegardes de l'ancien serveur : "` (trois essais). Contrôle par `nas -- cat config` :
   - code 0 : on continue ;
   - code 12 : « Mot de passe des sauvegardes incorrect. » ;
   - code 10 : « Aucune sauvegarde Octopus-ERP dans le dossier <dossier> du NAS. » ;
   - autre : « Sauvegardes du NAS illisibles (dossier <dossier>) : vérifiez le NAS et relancez. ».
6. `tms_lock 0` (saisie finie).
7. Liste : `nas -- snapshots --json --host tms` → `snapshot_rows`.
   - Liste vide : message du code 10.
   - Affichage : `  <n>. <paris_time>  version <v>  <étiquette>`.
   - Question « Laquelle remettre ? » [1], valeur entière entre 1 et n, sinon reposée une fois puis abandon.
8. Contrôles du snapshot choisi : `meta=$(nas -- dump <id> /backup-data/meta.env)`, en mémoire seulement.
   - APP_KEY présente, sinon refus.
   - `version_lt` installée < sauvegarde → `die "Cette sauvegarde vient de la version X, plus récente que la version installée (Y) : mettez d'abord à jour en X (ops/update.sh --version X), puis relancez."`.
   - `import_mode_check`.
9. Si `REPLACE=1` : reprise du mot de passe sur le dépôt local `L=$(env_get RESTIC_REPOSITORY)` (défaut `/var/backups/tms`), avec `G=$(env_get RESTIC_PASSWORD)` :
   - `L` s'ouvre avec `PASS` (`cat config` code 0) → rien à faire ;
   - `L` n'existe pas (code 10) → `env_set RESTIC_PASSWORD "$PASS"` seulement ;
   - sinon :
     1. id de la clé courante par `key list --json` avec `G` (champ `"current":true`) ;
     2. `key add --new-password-file /run/tms/newpass`, le fichier 600 de `$WORK` étant monté en lecture seule ;
     3. `env_set RESTIC_PASSWORD "$PASS"` ;
     4. `key remove <id>` avec `PASS`. En cas d'échec : `log_error` non bloquant.
   - Aucun mot de passe n'apparaît dans les arguments docker.
10. Sauvegarde de sécurité : `SAFETY=$(TMS_BACKUP_NO_REMOTE=1 "$TMS_OPS_DIR/backup.sh" --tag pre-import | tail -n 1)`, id hexadécimal exigé. `PHASE=restoring`.
    - À partir d'ici, un échec affiche : « Reconstruction interrompue. Pour revenir à l'état d'avant : ops/restore.sh --with-app-key <SAFETY> ».
    - Avant ce point, un échec affiche : « Reconstruction abandonnée : rien n'a été modifié. » (sauf `.env` et le dépôt local à l'étape 9 : le message le dit si l'étape 9 a eu lieu).
11. `KEEP=""`, ou `"worker scheduler"` si `REPLACE=0`. Puis `TMS_RESTORE_REPOSITORY="$REPO" TMS_RESTORE_PASSWORD="$PASS" TMS_RESTORE_SSH_KEY="$NAS_KEY" TMS_RESTORE_SSH_KNOWN_HOSTS="$NAS_KNOWN" TMS_RESTORE_KEEP_STOPPED="$KEEP" "$TMS_OPS_DIR/restore.sh" --with-app-key <id>`.
12. `summary=$("$TMS_OPS_DIR/after-restore.sh" --keep-stopped "$KEEP")`.
13. Fin selon la réponse :
    - `REPLACE=1` : `nas_save_settings`, puis imprimer sur stdout :
      - « Reconstruction terminée (sauvegarde du <date>, version <v>). Récapitulatif de contrôle : » ;
      - les six lignes ;
      - « Comptes : ceux de l'ancien serveur (mêmes identifiants, même double authentification). » ;
      - « La copie de chaque nuit reprend sur le NAS <hôte> (dossier <dossier>). » ;
      - « Mot de passe des sauvegardes : celui de l'ancien serveur (inchangé). » ;
      - « État d'avant : sauvegarde <SAFETY> (ops/restore.sh --with-app-key <SAFETY>). ».
    - `REPLACE=0` : `compose ps -q worker scheduler | xargs -r docker update --restart=no`, puis :
      - « Exercice réussi : la sauvegarde du <date> se remet en place. » ;
      - les six lignes ;
      - « Les envois automatiques (e-mails, Outlook) restent arrêtés sur cette machine. Ne la mettez pas à jour et effacez-la après l'exercice. ».

- [ ] **Step 1: Write the failing tests** (`nas-restore.bats`)
  - Mise en place de `nas-setup.bats` : copie de `lib.sh`, `nas-lib.sh`, `nas-restore.sh` et stubs ssh/sftp/keygen/keyscan/id.
  - Stub `docker` : journalise ses arguments ; codes et sorties restic pilotés par `MOCK_RESTIC_<cas>`. Il répond aussi à `compose … ps -q` (deux ids) et `update`.
  - Stubs `backup.sh`, `restore.sh`, `after-restore.sh` dans `$OPS` : ils journalisent leurs arguments et les variables `TMS_BACKUP_NO_REMOTE`, `TMS_RESTORE_*` (mot de passe : seulement `set` ou `unset`) ; `after-restore.sh` imprime six lignes factices.
  - Réponses par défaut : `nas.lan`, quatre fois Entrée, `o` (remplace), `o` (empreinte), puis Entrée (sauvegarde 1). Mot de passe par `TMS_NAS_RESTIC_PASSWORD`.
  - Tests :
    - `snapshot_rows: newest first, at most 20, version and label read from the tags` : JSON de 22 snapshots (le premier avec `"summary":{…}` imbriqué, un sans `version:`).
    - `paris_time: UTC time shown in Paris time` (`skip` si `date -d @0` échoue) : `2026-12-05T01:30:00Z` → `05/12/2026 à 02:30`.
    - `replace: restores the chosen backup from the NAS, then sets the nightly copy to the same folder`.
      - `restore.sh --with-app-key <id du plus récent>` est appelé avec `TMS_RESTORE_REPOSITORY=sftp:tms-backup@nas.lan:/tms-backups/tms` et le mot de passe `set`.
      - `KEEP_STOPPED` est vide.
      - `after-restore.sh` est appelé.
      - `.env` contient les trois `RESTIC_REMOTE_*` et `RESTIC_PASSWORD=<ancien>`.
      - La sortie contient le récapitulatif et « La copie de chaque nuit reprend ».
    - `the safety backup never copies to the NAS` : `backup.sh --tag pre-import` journalise `TMS_BACKUP_NO_REMOTE=1`, y compris quand `.env` a déjà `RESTIC_REMOTE_REPOSITORY` (relance après un « Oui »).
    - `replace: the old backup password is added to the local repository before the safety backup, the generated key removed`.
      - Ordre du journal : `key list`, `key add --new-password-file /run/tms/newpass`, appel de `backup.sh`, `key remove <id>`.
      - Aucun mot de passe dans le journal docker.
      - Le fichier du nouveau mot de passe n'existe plus à la fin.
    - `rerun: local repository already opened by the old password, no key change`.
    - `drill: worker and scheduler kept stopped and never restart, nothing written to the NAS nor to .env copy settings`.
      - `KEEP_STOPPED=worker scheduler` pour `restore.sh` et `after-restore.sh`.
      - `docker update --restart=no` est appelé.
      - Aucun appel restic `copy`, `init`, `forget`, `key`, ni `backup` vers `sftp:`.
      - `.env` sans `RESTIC_REMOTE_*`, `RESTIC_PASSWORD` inchangé.
      - La sortie contient « Exercice réussi ».
    - `drill refused on a server that already copies to the NAS, before any connection` : aucun appel ssh/sftp/docker.
    - `wrong backup password: French message, two more tries, nothing changed`.
      - Au clavier : trois saisies refusées, code ≠ 0, « Mot de passe des sauvegardes incorrect » trois fois.
      - Avec `TMS_NAS_RESTIC_PASSWORD` : une seule tentative.
      - `.env` identique, ni `backup.sh` ni `restore.sh` appelés.
    - `no backup in the NAS folder: says so, nothing changed` : code 10 et liste vide.
    - `backup newer than the installed version: refused with the update command`.
    - `choice out of range asked again, then abandoned`.
    - `passwords never on a command line nor in the output` : grep du mot de passe dans tous les journaux et la sortie → absent.

- [ ] **Step 2: Run** `bats ops/tests/nas-restore.bats` → FAIL (script absent).
- [ ] **Step 3: Implement** `nas-restore.sh` selon le déroulé. Ajouter `files.txt` et la liste facultative de `release.bats` (`docs/install.md`, `ops/nas-lib.sh`, `ops/nas-restore.sh`, `ops/nas-setup.sh`).
- [ ] **Step 4: Run** `bats ops/tests/nas-restore.bats ops/tests/nas-setup.bats ops/tests/release.bats ops/tests/lib.bats && shellcheck -x ops/*.sh` → PASS, propre.
- [ ] **Step 5: Commit** `feat(ops): guided rebuild of a lost server from the NAS backups`

---

### Task 6: `install.sh --depuis-nas`

**Files:**
- Modify: `tms/ops/install/install.sh`
- Test: `tms/ops/tests/install.bats`

**Interfaces:**
- Consumes: `ops/nas-restore.sh` du paquet (tâche 5).
- Produces:
  - **Activation** : `--depuis-nas`, ou `TMS_FROM_NAS=1` (environnement ou fichier `TMS_INSTALL_ENV` : ajouter la clé à `load_settings_file` et à `INSTALL_SETTINGS`). Elle est refusée avec `--import` (« --depuis-nas et --import ne se combinent pas. »).
  - **Comme `--import`** : `TMS_TENANT_NAME` par défaut `import`, pas de `tms:install`, `install_backup_timer`, puis `run_nas_restore`.
  - **Paquet sans `ops/nas-restore.sh`** (ancienne version) : `die "Cette version ne sait pas reprendre les sauvegardes du NAS : installez la dernière version."`, **avant** `write_env`.
  - **`run_nas_restore`** : sous-shell qui fait `unset $INSTALL_SETTINGS`, puis `exec "$TMS_DIR/ops/nas-restore.sh"` (stdin hérité). En cas d'échec : `ENV_WRITTEN=0` puis `die "La reprise depuis le NAS a échoué : corrigez la cause indiquée, puis relancez sudo $TMS_DIR/ops/nas-restore.sh (l'installation elle-même est terminée)."`.
  - **`print_summary`** en mode NAS :
    - « Données : reprises des sauvegardes du NAS » ;
    - les comptes comme pour l'import ;
    - aucun secret affiché, même avec `TMS_PRINT_SECRETS=1` ;
    - la ligne « Mot de passe des sauvegardes : celui de l'ancien serveur si ce serveur le remplace (voir le message de la reprise) ; APP_KEY : celle de l'ancien serveur. ».
  - **Usage** : `install.sh [--import <fichier d'export> | --depuis-nas]`.

- [ ] **Step 1: Write the failing tests** (`install.bats`, sur le modèle de `build_release_with_import_stub`) :
  - `build_release_with_nas_restore_stub` : `ops/nas-restore.sh` stub qui journalise son appel, l'état `set` ou `unset` de `TMS_DOMAIN`, `TMS_VERSION` et `TMS_FROM_NAS`, et son code (`MOCK_NAS_RC`).
  - `install --depuis-nas: no organisme nor administrator, backup timer, then nas-restore.sh` : pas de `tms:install` dans le journal docker, le stub est appelé, les réglages sont `unset`, le résumé contient « reprises des sauvegardes du NAS » et aucun `RESTIC_PASSWORD=`.
  - `TMS_FROM_NAS=1 from the settings file works like --depuis-nas`.
  - `--depuis-nas with --import is refused before anything`.
  - `a failed NAS restore keeps the installation and says how to run it again` : sortie avec `relancez sudo $TMS_DIR/ops/nas-restore.sh`.
  - `release without nas-restore.sh: refused before .env is written`.
- [ ] **Step 2: Run** (pile de test de l'installateur, en arrière-plan) `bats --filter 'depuis-nas|FROM_NAS|nas-restore' ops/tests/install.bats` → FAIL.
- [ ] **Step 3: Implement** dans `install.sh` (commentaire d'en-tête compris : usage `--depuis-nas`).
- [ ] **Step 4: Run** `bats ops/tests/install.bats` (en entier, en arrière-plan) et `shellcheck -x ops/install/*.sh` → PASS, propre.
- [ ] **Step 5: Commit** `feat(install): --depuis-nas rebuilds a lost server from the NAS backups`

---

### Task 7: Guides et journal des changements

**Files:**
- Modify: `tms/docs/install.md` (après la section NAS du chantier 1)
- Modify: `tms/docs/admin.md` (§ 17, rappel)
- Modify: `CHANGELOG.md` (section « Non publié »)

**Contenu (français simple, sans jargon) :**
- **`install.md` › « Reconstruire le serveur depuis le NAS »** :
  - En tête, l'avertissement : sans le mot de passe des sauvegardes de l'ancien serveur, rien n'est récupérable.
  - Ce qu'il faut avoir sous la main :
    - une machine Debian 12 / Ubuntu 24.04 ;
    - l'adresse du NAS ;
    - le mot de passe de l'utilisateur `tms-backup` ;
    - le mot de passe des sauvegardes ;
    - le nom de domaine.
  - La commande complète, sur le modèle de `--import` : `TMS_DOMAIN=… TMS_ADMIN_EMAIL=… bash -c "$(curl -fsSL <release>/install.sh)" install.sh --depuis-nas`.
  - Répondre « o » à « remplace-t-il l'ancien ? ».
  - Choisir la sauvegarde (la plus récente par défaut).
  - Lire le récapitulatif et le comparer à ce qu'on sait (nombre d'utilisateurs, d'entreprises).
  - Pointer le nom de domaine vers le nouveau serveur.
  - Après confirmation, retirer la clé de l'ancien serveur du NAS (File Station, `homes/tms-backup/.ssh/authorized_keys` : la ligne `tms-sauvegardes` la plus ancienne).
  - En cas d'échec : relancer `sudo /opt/tms/ops/nas-restore.sh` ; revenir en arrière avec la commande affichée.
- **`install.md` › « Exercice de reconstruction (une fois par an) »** :
  - Machine de test (pas le serveur en service : la commande le refuse).
  - Même commande, puis répondre « n ».
  - Vérifier le récapitulatif.
  - Limite : ne pas mettre la machine à jour ni lancer `docker compose up`, cela relancerait les envois.
  - Effacer la machine ensuite.
- **`admin.md` § 17** : deux phrases.
  - En cas de perte du serveur, voir `install.md` « Reconstruire le serveur depuis le NAS ».
  - Faire l'exercice une fois par an.
- **`CHANGELOG.md`** : une entrée « Reconstruction guidée d'un serveur perdu à partir des sauvegardes du NAS (`install.sh --depuis-nas`, `ops/nas-restore.sh`), avec un mode exercice ».

- [ ] **Step 1:** écrire les trois textes.
- [ ] **Step 2:** `bats ops/tests/release.bats` (le guide fait partie du paquet) → PASS.
- [ ] **Step 3: Commit** `docs: rebuild a lost server from the NAS, yearly drill`

---

## Vérification finale

- `shellcheck -x ops/*.sh ops/install/*.sh ops/release/*.sh` depuis `tms/`.
- `bats ops/tests/lib.bats ops/tests/restore.bats ops/tests/nas-setup.bats ops/tests/nas-restore.bats ops/tests/release.bats` (sans Docker).
- `bats ops/tests/backup.bats ops/tests/move.bats ops/tests/install.bats` (pile Docker, Colima, en arrière-plan).
- **Non couvert par les tests** : un vrai NAS Synology en SFTP (comme le chantier 1). À faire à la main, en exercice (« n »), avant de publier.
