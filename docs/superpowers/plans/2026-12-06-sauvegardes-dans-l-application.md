# Copie sur le NAS et export depuis la page Sauvegardes — plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** brancher le NAS, l'arrêter et préparer/télécharger l'export depuis Administration › Sauvegardes, sans terminal ni mot de passe lisible par l'application.

**Architecture:** l'application dépose des demandes JSON dans `storage/ops/` (mot de passe chiffré RSA-OAEP par le navigateur avec la clé publique de l'hôte) ; des unités systemd `.path` de l'hôte lancent `ops/nas-apply.sh` / `ops/export-apply.sh` en root, qui déchiffrent avec la clé privée de l'hôte, réutilisent `nas-lib.sh` / `export.sh` et écrivent un fichier d'état lu par la page.

**Tech Stack:** bash + systemd + OpenSSH + openssl (hôte), bats ; Laravel 12, Inertia React, WebCrypto, Pest.

**Spec:** `docs/superpowers/specs/2026-12-06-sauvegardes-dans-l-application-design.md`

## Global Constraints

- Aucun mot de passe (NAS, export) en clair : ni sur disque, ni en argument de commande, ni dans un journal, `audit_logs`, la session ou une réponse ; le serveur web ne reçoit que le chiffré (base64 d'un bloc RSA 3072 = 384 octets).
- Clé privée `/root/.ssh/tms_ops_request.key` (600) hors du volume ; clé publique `storage/ops/request-key.pem`.
- Fichiers d'échange dans `storage/ops/` seulement (jamais `storage/app`), écrits atomiquement, jamais à travers un `ops/` en lien symbolique.
- Droit `settings.manage`, mode mono seulement (404 en multi), `password.confirm`, limiteur 5 par heure par utilisateur, audit sans secret.
- Messages en français, sans texte brut de ssh/sftp/restic.
- Un réglage refusé ne modifie ni `.env` ni `tms_nas_known_hosts`.
- `nas-apply.sh` ne tient jamais le verrou `/opt/tms/.ops.lock` pendant une copie.
- Design system (`DESIGN.md`), composants shadcn existants ; formats français.
- Tests ciblés en local (skill `tms-worktree-tests`) ; bats sans Docker pour les nouveaux scripts.

## Review Focus

1. Mot de passe NAS contenant `'`, `"`, `$`, espace ou retour : arrive intact à ssh via `SSH_ASKPASS` (test bats avec ces caractères).
2. Empreinte du NAS changée sans la case cochée : refus, `.env` et `known_hosts` identiques octet pour octet.
3. Deux demandes rapprochées (double clic, deux administrateurs) : une seule traitée à la fois ; la seconde voit « une opération est en cours ».
4. Export téléchargé par un autre administrateur que le demandeur : 403 ; export expiré ou fichier modifié : 410.
5. Serveur pas encore mis à jour (pas de `request-key.pem`) : sections désactivées avec « Le serveur n'est pas prêt », aucune demande écrite.

---

### Task 1: socle hôte — clé de demandes, lecture des demandes, unités

**Files:**
- Modify: `tms/ops/lib.sh` (après `enable_backup_requests`)
- Modify: `tms/ops/install/install.sh`, `tms/ops/update.sh` (appel de `enable_ops_requests` à la place de `enable_backup_requests`)
- Test: `tms/ops/tests/lib.bats`

**Interfaces:**
- Produces:
  - `env_unset <NAME>` : retire la ligne `NAME=` de `$TMS_ENV_FILE` (mode et propriétaire gardés) ;
  - `ops_request_key_ensure <volume>` : crée une fois `$TMS_SSH_DIR/tms_ops_request.key` (RSA 3072, 600) et (ré)écrit `ops/request-key.pem` (640, utilisateur de l'application) ;
  - `ops_json_read <volume> <nom>` : imprime le JSON de `ops/<nom>` (rien et code 1 si absent ou `ops/` en lien symbolique) ;
  - `ops_take_request <volume> <nom>` : `ops_json_read` puis `ops_remove` (la demande est consommée avant tout traitement) ;
  - `ops_decrypt <base64>` : déchiffre avec la clé privée (`openssl pkeyutl -decrypt -inkey … -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 -pkeyopt rsa_mgf1_md:sha256`), lit le chiffré sur stdin (jamais en argument), imprime le clair ;
  - `enable_ops_requests` : `enable_backup_requests`, `ops_request_key_ensure`, puis unités `tms-nas-request.{path,service}` (`$TMS_DIR/ops/nas-apply.sh`) et `tms-export-request.{path,service}` (`$TMS_DIR/ops/export-apply.sh`), même modèle que `tms-backup-request.*` (sans `ExecStartPre` de suppression : le script consomme lui-même la demande).

- [ ] **Step 1: tests bats** dans `lib.bats` : `env_unset` retire seulement la ligne visée et garde le mode 600 ; `ops_request_key_ensure` crée la clé une fois (deuxième appel : même empreinte) ; chiffrer avec `openssl pkeyutl -encrypt` (OAEP SHA-256) la chaîne `pa'ss "w$rd` puis `ops_decrypt` la rend identique ; `enable_ops_requests` écrit les quatre unités (docker et systemctl simulés comme les tests existants de `enable_backup_requests`).
- [ ] **Step 2:** `bats ops/tests/lib.bats` → Expected: les nouveaux tests échouent (fonctions absentes).
- [ ] **Step 3:** implémenter les fonctions ci-dessus.
- [ ] **Step 4:** `bats ops/tests/lib.bats ops/tests/install.bats ops/tests/update.bats && shellcheck -x ops/*.sh` → Expected: tout vert.
- [ ] **Step 5:** commit `feat(ops): request key, request reading and units for the Backups page`.

### Task 2: `ops/nas-apply.sh` — brancher et arrêter le NAS sans question

**Files:**
- Create: `tms/ops/nas-apply.sh`
- Modify: `tms/ops/nas-lib.sh` (mode non interactif : `NAS_NONINTERACTIVE=1` saute la confirmation d'empreinte et redirige `say` vers une variable de message ; validation des champs extraite de `nas_ask_settings` dans `nas_validate_settings`)
- Modify: `tms/ops/release/files.txt` (nouveaux scripts, facultatifs comme `nas-setup.sh`)
- Test: `tms/ops/tests/nas-apply.bats` (stubs de `nas-setup.bats`)

**Interfaces:**
- Consumes: Task 1 (`ops_take_request`, `ops_decrypt`, `ops_json_write`, `env_unset`, `tms_lock`).
- Produces: `ops/nas-status.json` = `{state, action, started_at, finished_at, message, host, folder, fingerprint, fingerprint_changed}` ; à la réussite d'un branchement, `ops/backup-request.json` (`{requested_at, requested_by_id}` repris de la demande).

Comportement (spec § 4.3) : verrou (pris → `failed` « Une autre opération est en cours sur le serveur, réessayez dans quelques minutes. ») ; `running` écrit dès le début ; validation ; empreinte : nouvelle adresse = retenue, même empreinte = rien, autre empreinte sans `accept_new_host_key` = refus (`fingerprint_changed: true`, message exact de la spec) ; mot de passe via `SSH_ASKPASS` (script temporaire 700 dans `$WORK` qui fait `printf '%s\n' "$NAS_PASSWORD"`, variable exportée seulement pour `nas_install_key`, `SSH_ASKPASS_REQUIRE=force`, `DISPLAY=:0`, `setsid` ou stdin `/dev/null`) ; succès → `nas_save_settings`, `done` avec « Le NAS est branché. La première copie démarre : elle peut durer longtemps la première fois. », verrou relâché, demande de sauvegarde écrite. `disconnect` : `.env` sauvegardé, trois variables retirées, `done` avec le message de la spec. Messages d'échec = ceux de `nas-lib.sh` sans la ligne de clé publique.

- [ ] **Step 1: tests bats** : branchement réussi (status `done`, `.env` réglé, `backup-request.json` écrit, aucun appel à `backup.sh`) ; mot de passe `pa'ss "w$rd x` reçu tel quel par le stub ssh via `$SSH_ASKPASS` et absent de tout journal et de `nas-status.json` ; dossier absent → `failed`, `.env` inchangé ; empreinte changée → `failed`, `fingerprint_changed: true`, `.env` et `known_hosts` inchangés (`cmp`) ; même cas avec `accept_new_host_key: true` → `done`, nouvelle empreinte ; verrou pris → `failed` sans connexion ; champs invalides (`host` avec espace, port 70000) → `failed` sans ssh ; `disconnect` → variables retirées, clé gardée ; demande absente → sortie 0 sans rien écrire.
- [ ] **Step 2:** `bats ops/tests/nas-apply.bats` → Expected: échec (script absent).
- [ ] **Step 3:** implémenter `nas-apply.sh` et le mode non interactif de `nas-lib.sh`.
- [ ] **Step 4:** `bats ops/tests/nas-apply.bats ops/tests/nas-setup.bats ops/tests/nas-restore.bats ops/tests/release.bats && shellcheck -x ops/*.sh` → Expected: vert (nas-setup inchangé).
- [ ] **Step 5:** commit `feat(ops): non-interactive NAS connect and disconnect for the Backups page`.

### Task 3: `ops/export-apply.sh` — export préparé pour téléchargement

**Files:**
- Create: `tms/ops/export-apply.sh`
- Modify: `tms/ops/backup.sh` (ménage : `ops/exports/*` dont `export-status.json.expires_at` est passé)
- Test: `tms/ops/tests/export-apply.bats` (`export.sh` simulé)

**Interfaces:**
- Consumes: Task 1.
- Produces: `ops/exports/<fichier>.tar` (640, utilisateur de l'application) et `ops/export-status.json` = `{state, started_at, finished_at, message, file, size_bytes, sha256, expires_at, requested_by_id}`.

Comportement (spec § 4.4) : consomme la demande, déchiffre, efface l'export précédent, vérifie l'espace libre du volume (≥ 2 × `size_bytes` du dernier `backup-status.json`, sinon `failed` « Pas assez de place sur le serveur pour préparer l'export. »), lance `export.sh --output <dossier temporaire root 700>` avec `TMS_EXPORT_PASSWORD` dans l'environnement (jamais `--stop`), puis copie le fichier dans `ops/exports/` par le conteneur restic (comme `ops_json_write` : propriétaire = utilisateur de l'application, 640), supprime le temporaire, écrit `done` avec `expires_at` = +24 h.

- [ ] **Step 1: tests bats** : réussite (fichier dans `ops/exports`, SHA-256 juste, `expires_at` +24 h, `requested_by_id` recopié, `export.sh` appelé sans `--stop`, mot de passe passé par l'environnement et absent de la ligne de commande et des journaux) ; échec de `export.sh` → `failed`, rien dans `ops/exports` ; place insuffisante → `failed` sans appel à `export.sh` ; export précédent effacé.
- [ ] **Step 2:** `bats ops/tests/export-apply.bats` → Expected: échec.
- [ ] **Step 3:** implémenter ; ménage des exports expirés dans `backup.sh`.
- [ ] **Step 4:** `bats ops/tests/export-apply.bats ops/tests/backup.bats ops/tests/release.bats && shellcheck -x ops/*.sh` (backup.bats seulement s'il tourne sans Docker ; sinon le lancer par la pile) → Expected: vert.
- [ ] **Step 5:** commit `feat(ops): export prepared from the Backups page`.

### Task 4: application — demandes, routes, téléchargement

**Files:**
- Create: `tms/app/Modules/Core/Backups/OpsRequests.php`
- Modify: `tms/app/Modules/Core/Backups/BackupController.php`, `tms/routes/backups.php`, `tms/app/Providers/AppServiceProvider.php` (ou là où sont les limiteurs : `backup-ops`, 5/heure par utilisateur)
- Test: `tms/tests/Feature/Core/BackupsTest.php`

**Interfaces:**
- Produces (`OpsRequests`, statique, même style que `BackupStatus`) :
  - `publicKey(): ?string` (contenu de `request-key.pem`, null si absent) ;
  - `writeNas(array $fields, string $userId): bool`, `writeNasDisconnect(string $userId): bool`, `writeExport(string $passwordEncrypted, string $userId): bool` (écriture atomique comme `writeRequest`) ;
  - `nasStatus(): ?array`, `exportStatus(): ?array` (état `running` de plus de 15 min lu comme `failed` « le serveur n'a pas répondu ») ;
  - `pending(string $name): bool` (demande de moins de 10 min) ;
  - `exportFile(): ?string` (chemin si présent, non expiré, SHA-256 juste).
- Routes (préfixe existant `admin/sauvegardes`, noms `admin.backups.*`) : `POST nas` (`nas`), `POST nas/arreter` (`nas.disconnect`), `POST export` (`export`), `GET export/telecharger` (`export.download`) ; les trois POST avec `password.confirm` et `throttle:backup-ops`.
- Props ajoutées à `show` : `request_key`, `nas` (état, hôte, dossier, empreinte, `fingerprint_changed`, en attente), `export` (état, taille formatée, `expires_at`, `mine: bool`, nom du demandeur), `remote_failed: bool` (dernière sauvegarde : `remote.configured && remote.success === false`).

Validation : `host` (regex de `nas_parse_host`), `port` 1–65535, `user` et `folder` `^[A-Za-z0-9._-]+$`, `password_encrypted` base64 décodant en 384 octets, `accept_new_host_key` booléen. Refus en 409 (`UserFacingHttpException`) si une demande ou une opération est en cours ; `ERROR_NOT_READY` sans clé publique ou sans dossier. Audit `backup.nas.requested` (hôte, dossier), `backup.nas.disconnect_requested`, `backup.export.requested`, `backup.export.downloaded` — jamais le chiffré.

- [ ] **Step 1: tests Pest** : chaque POST écrit le bon fichier avec exactement les champs attendus (le chiffré tel quel, aucun autre secret) ; sans `password.confirm` récent → redirection vers la confirmation ; utilisateur sans `settings.manage` → 403 ; mode multi → 404 ; sans `request-key.pem` → erreur `ERROR_NOT_READY`, aucun fichier ; chiffré mal formé → erreur de validation ; demande déjà en attente → 409 ; téléchargement par le demandeur → 200 et fichier ; par un autre administrateur → 403 ; expiré ou SHA-256 faux → 410 ; `running` de 16 min → affiché `failed` ; audit sans `password_encrypted` ; props `remote_failed`.
- [ ] **Step 2:** `t.sh test --filter=BackupsTest` → Expected: nouveaux tests rouges.
- [ ] **Step 3:** implémenter.
- [ ] **Step 4:** `t.sh test --filter='BackupsTest|Arch'`, pint, phpstan → Expected: vert.
- [ ] **Step 5:** commit `feat(core): NAS and export requests from the Backups page`.

### Task 5: page — sections NAS et export

**Files:**
- Modify: `tms/resources/js/pages/admin/backups.tsx`
- Create: `tms/resources/js/lib/encrypt-for-server.ts` (`encryptForServer(pem: string, secret: string): Promise<string>` : import SPKI, `RSA-OAEP` SHA-256, base64)

Contenu (spec § 4.3, § 4.4) : section « Copie sur le NAS » (état en une phrase ; formulaire adresse, port 22 par défaut, utilisateur `tms-backup` par défaut, dossier `tms-backups` par défaut, mot de passe sans attribut `name` ; case « J'ai réinstallé ou remplacé ce NAS » seulement si `fingerprint_changed` ; bouton « Brancher le NAS » ; bouton « Arrêter la copie sur le NAS » si réglé, avec confirmation) ; section « Exporter pour déménager » (texte de la spec, mot de passe ×2, ≥ 12 caractères, comparé dans le navigateur ; « Préparer l'export » ; lien « Télécharger » si `mine`, sinon la phrase sur l'export d'un autre) ; dernier résultat « La copie sur le NAS a échoué » quand `remote_failed` ; rechargement `router.reload({ only: [...] })` toutes les 5 s tant qu'une demande est en attente ou `running` ; sections désactivées avec `ERROR_NOT_READY` sans `request_key`.

- [ ] **Step 1:** implémenter (pas de test unitaire front dans le projet ; la vérification est lint/types/build + essai manuel Step 3).
- [ ] **Step 2:** `t.sh front` → Expected: lint, types, build OK.
- [ ] **Step 3:** essai sur la pile locale : `request-key.pem` posé à la main dans `storage/ops`, envoi du formulaire, contrôle que `nas-request.json` contient un chiffré que `openssl pkeyutl -decrypt` rend égal au mot de passe tapé.
- [ ] **Step 4:** commit `feat(ui): NAS and export sections on the Backups page`.

### Task 6: documentation

**Files:** `tms/docs/admin.md` (§ 17), `tms/docs/install.md` (renvoi vers la page avant `nas-setup.sh`), `tms/resources/guide/administration/*` (section Sauvegardes existante ; `UserGuideCoverageTest`), `tms/CHANGELOG.md` (`[Non publié]`), `CLAUDE.md` (bloc « Sauvegardes (0.8.2) » : fichiers d'échange et clé de demandes), `tms/docs/data-dictionary.md` si les fichiers d'échange y sont listés.

- [ ] **Step 1:** rédiger.
- [ ] **Step 2:** `t.sh test --filter=UserGuide` → Expected: vert.
- [ ] **Step 3:** commit `docs: NAS copy and export from the Backups page`.
