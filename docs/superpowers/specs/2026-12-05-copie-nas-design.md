# Copie des sauvegardes sur un NAS : commande guidée (design)

Date : 2026-12-05. Statut : validé par l'utilisateur.

## Intention

L'administrateur de CAP FORMATION n'est pas développeur. Aujourd'hui les sauvegardes (restic, `ops/backup.sh`)
restent sur le serveur : une panne, un vol ou un incendie emporterait l'application **et** ses sauvegardes. La copie
hors site existe depuis la 0.8.2 (`RESTIC_REMOTE_*`, `restic_remote_copy` dans `ops/lib.sh`) mais se règle à la main
(six commandes, une empreinte SSH à vérifier, `.env` à éditer) : il ne sait pas le faire.

Ce chantier est le premier de trois (ordre convenu) :
1. **survivre à la perte du serveur** (ce document) ;
2. restaurer seul (à concevoir ensuite) ;
3. récupérer un élément effacé par erreur sans écraser le reste (à concevoir ensuite).

Contexte : le serveur et le NAS sont **dans les mêmes locaux** (bureau). Deux étages : (1) Octopus-ERP copie chaque
nuit ses sauvegardes sur le NAS ; (2) le NAS envoie lui-même une copie hors du bureau (fonction du NAS, sans code
Octopus-ERP). Marque du NAS non précisée : guide pour Synology (le plus courant) et indications génériques.

## Objectifs

- Une commande unique, interactive, en français : `sudo /opt/tms/ops/nas-setup.sh`.
- Elle demande : adresse du NAS (port facultatif, 22 par défaut), utilisateur (défaut `tms-backup`), dossier
  (défaut `tms-backups`), puis le mot de passe de cet utilisateur **une seule fois**.
- Elle crée la clé SSH dédiée (`/root/.ssh/tms_nas`, ed25519, sans phrase, 600), relève l'empreinte du NAS
  (`/root/.ssh/tms_nas_known_hosts`), dépose la clé publique sur le NAS **par SFTP** (fonctionne sur Synology où
  l'utilisateur n'a pas de shell), vérifie la connexion par clé sans mot de passe, écrit les variables dans `.env`
  (`RESTIC_REMOTE_REPOSITORY=sftp:…`, `RESTIC_REMOTE_SSH_KEY`, `RESTIC_REMOTE_SSH_KNOWN_HOSTS`) par `env_set`, puis
  lance `ops/backup.sh --tag manuel` et annonce « ✓ Copie sur le NAS réussie » ou la cause de l'échec en français.
- Relancer la commande remplace le réglage (changement de NAS) ; l'ancien `.env` est gardé en `.env.bak-<date>` (600).
- Guide pas à pas dans `tms/docs/install.md` : préparer le NAS (SFTP, utilisateur, dossier, service « Accueil de
  l'utilisateur » sur Synology), lancer la commande, lire le résultat sur Administration › Sauvegardes ; étage 2 :
  copie du NAS vers le cloud (Hyper Backup chez Synology, Hybrid Backup Sync chez QNAP), en rappelant que les données
  sont déjà chiffrées par restic.

## Non-objectifs

- Écran de réglage dans l'application (l'application ne détient aucun secret de sauvegarde : règle de la 0.8.2).
- Restauration depuis le NAS (chantier 2).
- Stockage S3 guidé (reste documenté à la main).
- Configurer la copie du NAS vers le cloud à la place de l'utilisateur.

## Anti-objectifs

- Mot de passe du NAS enregistré, passé en argument, affiché ou écrit dans un journal.
- Clé privée affichée ou copiée ailleurs que `/root/.ssh`.
- Copie qui accepterait ensuite un autre appareil que le NAS (StrictHostKeyChecking reste `yes`).
- Laisser un `.env` à moitié écrit ou des réglages pointant vers un NAS injoignable sans le dire.

## Contraintes

- Bash, `ops/lib.sh` (`require_root`, `load_env`, `env_set`, `log_info`, `log_error`, `die`, `tms_lock` si besoin),
  shellcheck propre, tests bats (`ops/tests/`, ssh/sftp/ssh-keyscan simulés comme dans `lib.bats`).
- Outils de l'hôte : `ssh-keygen`, `ssh-keyscan`, `sftp` (openssh-client, présent sur Debian/Ubuntu ; sinon message
  clair qui dit quoi installer).
- Format de l'adresse de dépôt existant : `sftp:<user>@<hôte>:/<dossier>/tms` (port ≠ 22 :
  `sftp://<user>@<hôte>:<port>//<dossier>/tms`), conforme à `install.md`.
- Messages en français, sans jargon quand c'est possible.

## Approches envisagées

- **A. Commande guidée** (retenue) : simple pour l'utilisateur, garde les secrets hors de l'application, réutilise
  tout le mécanisme existant.
- B. Guide pas à pas seul : rien à développer mais six commandes recopiées, risque d'erreur.
- C. Écran dans l'application : confortable mais l'application devrait détenir clé SSH et accès hôte ; contraire au
  modèle de sécurité de la 0.8.2.

## Décisions de l'utilisateur

- Copie hors site sur le NAS du bureau ; commande guidée ; plan approuvé tel que présenté.

## Choix laissés au développeur (et pris ici)

- **Empreinte du NAS** : relevée à la première connexion (`ssh-keyscan`), affichée pour information ; l'utilisateur
  confirme (o/n). Peu de NAS l'affichent dans leur interface : vérification « à la première utilisation », ensuite
  tout changement est refusé. Documenté.
- **Dépôt de la clé** : une seule session SFTP authentifiée par mot de passe (saisi par l'invite de `sftp`/`ssh`
  elle-même, jamais par le script), via une connexion SSH partagée (`ControlMaster`/`ControlPath` dans un dossier
  temporaire 700, fermée à la fin) pour ne demander le mot de passe qu'une fois : lire `.ssh/authorized_keys`
  s'il existe, ajouter la clé si absente, réécrire, droits 700/600.
- Si le dépôt de clé échoue : afficher la clé publique et la marche à suivre manuelle (File Station), sans rien écrire
  dans `.env`.
- Le dossier distant `tms` est créé par restic au premier passage (`init`), comme aujourd'hui.
- Pas de verrou de maintenance pendant le réglage ; `backup.sh` prend le sien.
