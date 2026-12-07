# Copie sur le NAS et export depuis Administration › Sauvegardes — conception

Date : 2026-12-06. Suite de `2026-12-05-copie-nas-design.md` (PR #131, scripts NAS) et de la 0.8.2 (`2026-11-17-0.8.2-sauvegardes-design.md`, échange hôte ↔ application).

## 1. Intention

L'administrateur de CAP FORMATION gère seul le serveur, sans développeur ni habitude du terminal. Il doit pouvoir, depuis Octopus-ERP :

- brancher la copie des sauvegardes sur son NAS (Synology DSM 7), puis voir chaque jour si elle a marché ;
- préparer et télécharger le fichier de déménagement (export chiffré).

Aujourd'hui ces deux gestes demandent `sudo /opt/tms/ops/nas-setup.sh` et `sudo /opt/tms/ops/export.sh` dans un terminal.

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :

- Section « Copie sur le NAS » de la page Administration › Sauvegardes : formulaire (adresse, port, utilisateur, dossier, mot de passe du NAS), résultat en français, état de la dernière copie, réglage modifiable (autre NAS), bouton « Arrêter la copie sur le NAS ».
- Section « Exporter pour déménager » : mot de passe de l'export saisi deux fois, préparation par le serveur, téléchargement pendant 24 h.
- Quand la copie de la nuit sur le NAS a échoué, la page le dit en ces termes (« La copie sur le NAS a échoué ») au lieu d'un « Sauvegarde échouée » générique. La pastille rouge du menu est déjà allumée dans ce cas (`backup.sh` échoue si la copie échoue) : rien ne change pour elle.

Non-objectifs (restent des commandes) :

- reconstruire un serveur perdu (`install.sh --depuis-nas`, PR #131) : l'application n'existe plus à ce moment ;
- installer une mise à jour (`update.sh`) : si elle casse l'application, le bouton disparaîtrait avec elle ;
- importer un export (`import.sh`) ; restaurer une sauvegarde.

Anti-objectifs (échec même si « ça marche ») :

- un mot de passe (NAS ou export) lisible par l'application, écrit en clair sur disque, dans un journal, dans `audit_logs` ou dans la session ;
- l'application qui obtient un accès Docker, root, la clé SSH du NAS ou le mot de passe restic ;
- un réglage qui casse les sauvegardes locales : un NAS refusé ne change rien au `.env`.

## 3. Approches considérées

- **A. Mot de passe saisi dans la page, chiffré pour le serveur seul** (retenue par l'utilisateur). Le navigateur chiffre le mot de passe avec une clé publique dont seul l'hôte a la clé privée ; l'hôte dépose la clé SSH du NAS comme `nas-setup.sh`, puis oublie le mot de passe. Un seul écran, rien à faire dans DSM sauf créer l'utilisateur et le dossier.
- B. Clé publique affichée, déposée à la main dans File Station (`homes/<user>/.ssh/authorized_keys`). Aucun mot de passe dans l'application, mais DSM refuse souvent la clé (dossier caché, service « Accueil de l'utilisateur », droits du fichier) : trop fragile pour un non-développeur.
- C. Mot de passe du NAS gardé en permanence (chiffré) pour SFTP. Écartée : un secret permanent de plus sur le serveur.

## 4. Conception

### 4.1 Principe : demandes déposées, exécutées par l'hôte

Même mécanique que « Sauvegarder maintenant » (0.8.2) : l'application écrit un fichier JSON dans `storage/ops/` (volume `storage`, hors `storage/app`) ; une unité systemd `.path` de l'hôte le voit et lance un script en root ; le script écrit un fichier d'état que l'application lit. L'application n'a toujours ni socket Docker, ni secret restic, ni clé SSH.

Fichiers (tous dans `storage/ops/`) :

| Fichier | Écrit par | Contenu |
|---|---|---|
| `request-key.pem` | hôte | clé publique RSA (3072 bits) de chiffrement des demandes |
| `nas-request.json` | application | `{action: connect|disconnect, requested_at, requested_by_id, host, port, user, folder, password_encrypted, accept_new_host_key}` |
| `nas-status.json` | hôte | `{state: running|done|failed, action, started_at, finished_at, message, host, folder, fingerprint, fingerprint_changed}` |
| `export-request.json` | application | `{requested_at, requested_by_id, password_encrypted}` |
| `export-status.json` | hôte | `{state, started_at, finished_at, message, file, size_bytes, sha256, expires_at}` |
| `exports/<fichier>.tar` | hôte | l'export, lisible par l'utilisateur de l'application, mode 640 |

### 4.2 Chiffrement des mots de passe

- L'hôte crée une fois une paire RSA 3072 (`openssl genpkey`), clé privée `/root/.ssh/tms_ops_request.key` (600, jamais dans le volume), clé publique copiée dans `storage/ops/request-key.pem`. Créée par l'installateur et `update.sh` (idempotent, comme `enable_backup_requests`).
- La page reçoit la clé publique en prop ; le navigateur chiffre le mot de passe par WebCrypto (`RSA-OAEP`, SHA-256) et n'envoie que le résultat en base64. Le champ en clair n'est jamais soumis (pas d'attribut `name`).
- Le serveur web vérifie seulement la forme (base64, longueur d'un bloc RSA 3072) ; il ne peut pas déchiffrer.
- L'hôte supprime le fichier de demande **avant** de déchiffrer (`openssl pkeyutl -decrypt -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256`), garde le mot de passe en mémoire seulement (variable, jamais en argument de commande ni en fichier) et l'oublie à la fin.
- Sans clé publique (serveur pas encore mis à jour) : les sections affichent « Le serveur n'est pas prêt » (comme `ERROR_NOT_READY`).

### 4.3 Copie sur le NAS

Hôte : `ops/nas-apply.sh` (nouveau), version non interactive de `nas-setup.sh` réutilisant `nas-lib.sh` :

1. verrou `/opt/tms/.ops.lock` (comme `backup.sh`) ; si pris : état `failed`, « Une autre opération est en cours sur le serveur, réessayez dans quelques minutes. » ;
2. revalide adresse, port, utilisateur, dossier avec les mêmes règles que `nas_ask_settings` ;
3. `nas_connect` sans question. Code de sécurité (empreinte) du NAS :
   - adresse jamais vue (absente de `tms_nas_known_hosts`) : retenu sans confirmation, affiché dans le résultat ;
   - adresse déjà connue avec la même empreinte : rien à faire ;
   - adresse déjà connue avec une **autre** empreinte : refus (`failed`, `fingerprint_changed: true`, `.env` et `known_hosts` inchangés) avec le message « Le NAS {hôte} ne présente plus le même code de sécurité. Si vous l'avez réinstallé ou remplacé, cochez « J'ai réinstallé ou remplacé ce NAS » et recommencez ; sinon, ne continuez pas et faites vérifier votre réseau. » La case n'apparaît sur la page qu'après ce refus ; cochée (`accept_new_host_key: true`), la nouvelle empreinte remplace l'ancienne.

   Le mot de passe est fourni à `ssh` par `SSH_ASKPASS` (petit script qui lit une variable d'environnement, `SSH_ASKPASS_REQUIRE=force`), jamais en argument ;
4. si la clé seule ne suffit pas, ou dossier absent : état `failed` avec le message de `nas-lib.sh` (sans la ligne de clé publique ni texte brut du serveur), `.env` inchangé ;
5. sinon `nas_save_settings`, état `done` (« Le NAS est branché. La première copie démarre : elle peut durer longtemps la première fois. »), verrou relâché, puis écriture d'une demande `backup-request.json` (mécanique existante de « Sauvegarder maintenant ») : la première copie est une sauvegarde ordinaire, suivie par l'état « Sauvegarde en cours » déjà affiché. Le verrou n'est jamais tenu pendant la copie par `nas-apply.sh`.

Arrêt (`action: disconnect`) : verrou, `.env` sauvegardé puis `RESTIC_REMOTE_REPOSITORY`, `RESTIC_REMOTE_SSH_KEY`, `RESTIC_REMOTE_SSH_KNOWN_HOSTS` retirés (nouvelle fonction `env_unset` de `lib.sh`), état `done` (« La copie sur le NAS est arrêtée. Les sauvegardes déjà copiées restent sur le NAS. »). Clé SSH et `known_hosts` gardés (rebrancher le même NAS reste possible). Pas de mot de passe NAS demandé pour arrêter.

Un état `running` de plus de 15 minutes (date de `started_at`) est périmé : la page l'affiche comme « échoué (le serveur n'a pas répondu) » et une nouvelle demande est permise.

`nas-lib.sh` gagne un mode non interactif (pas de `ask`, messages vers le fichier d'état) ; `nas-setup.sh` garde son comportement.

Unités : `tms-nas-request.path` / `.service` (même modèle que `tms-backup-request.*`), créées par une fonction `enable_ops_requests` de `lib.sh` qui englobe aussi la clé RSA et les unités d'export ; appelée par l'installateur et `update.sh`.

Application :

- `NasSettings` (Core\Backups) : lecture du réglage actuel affichable (hôte, dossier) depuis `nas-status.json` et `backup-status.json.remote` ; écriture de la demande ; une demande de plus de 10 min est périmée (`REQUEST_STALE_MINUTES`).
- Routes `POST admin/sauvegardes/nas` et `POST admin/sauvegardes/nas/arreter` (droit `settings.manage`, mode mono seulement, mot de passe de l'utilisateur reconfirmé — `password.confirm` —, limiteur 5 par heure) ; audit `backup.nas.requested` / `backup.nas.disconnect_requested` avec hôte et dossier seulement.
- Page : section « Copie sur le NAS » : état actuel (« Copie sur le NAS 192.168.1.20, dossier tms-backups : réussie cette nuit à 02 h 14 » / « échouée » / « non réglée »), formulaire, et pendant le traitement « Branchement en cours… » (la page se recharge toutes les 5 s tant que `state = running` ou que la demande est en attente).
- Pastille du menu (`backup_alert`) : inchangée. Un essai de branchement raté ne l'allume pas (l'ancien réglage marche toujours) : l'erreur s'affiche sur la page seulement.

### 4.4 Export pour déménager

Hôte : `ops/export-apply.sh` (nouveau) : supprime la demande, déchiffre, lance `export.sh --output storage/ops/exports` avec `TMS_EXPORT_PASSWORD` dans l'environnement (jamais `--stop` : l'application doit rester en ligne pour le téléchargement), rend le fichier lisible par l'utilisateur de l'application (640, groupe de `www-data` du conteneur), écrit `export-status.json` (nom, taille, SHA-256, `expires_at` = +24 h). Un seul export gardé : le précédent est effacé au début. Les exports expirés sont effacés par `tms-backup.timer`/`backup.sh` (étape de ménage) et au début d'un nouvel export. Espace disque : si l'espace libre du volume est inférieur à 2 fois la taille de la dernière sauvegarde, refus avec message.

Application :

- Route `POST admin/sauvegardes/export` (mêmes gardes que le NAS ; mot de passe ≥ 12 caractères, saisi deux fois, comparé dans le navigateur ; le serveur ne voit que le chiffré) ; audit `backup.export.requested`.
- Route `GET admin/sauvegardes/export/telecharger` : réservée à **l'utilisateur qui a demandé l'export** (`requested_by_id`, recopié par l'hôte dans `export-status.json` ; 403 sinon). Sert le fichier s'il existe, n'est pas expiré et que son SHA-256 correspond (sinon 410 « L'export n'est plus disponible : préparez-en un nouveau. ») ; audit `backup.export.downloaded`. Les autres administrateurs voient seulement « Un export préparé par {nom} est disponible jusqu'au {date} ».
- Page : section « Exporter pour déménager » avec un texte court : l'export contient toutes les données, protégées par ce mot de passe (sans lui, illisible ; il n'est gardé nulle part) ; pour un vrai déménagement, faire l'export en dernier, hors des heures de travail, puis suivre la procédure d'import (`docs/install.md`).

### 4.5 Ce qui ne change pas

`nas-setup.sh`, `export.sh`, `import.sh`, `nas-restore.sh` restent utilisables en terminal. Aucune table nouvelle. Mode multi-organismes : sections absentes (comme la page).

## 5. Contraintes

- Français partout, formats français ; messages d'erreur sans texte brut du serveur SSH ni de restic.
- Aucun secret dans le dépôt, les journaux, `audit_logs`, la session Laravel (`dontFlash`), ni en argument de commande (visible dans `ps`).
- Design system (`DESIGN.md`), composants shadcn existants.
- Tests : Pest pour l'application (demandes, gardes, téléchargement, pastille), bats pour `nas-apply.sh`, `export-apply.sh`, `enable_ops_requests` (ssh/sftp/openssl simulés comme `nas-setup.bats`), Playwright facultatif.
- Guides : `admin.md` § 17, `install.md` (renvoi vers la page), guide intégré (`resources/guide`) pour la section administration, CHANGELOG.
- Branche `claude/backups-page`, partie de `claude/nas-setup` (PR #131) : elle ne peut sortir qu'après elle.

## 6. Décisions laissées au constructeur

- Noms exacts des classes, composants et textes secondaires, dans le style de la page existante.
- Intervalle de rechargement de la page (5 s proposé).
- Forme exacte du ménage des exports expirés, tant que rien n'est gardé plus de 24 h après expiration.

## 7. Choix faits par Claude (à vérifier par l'utilisateur)

- Empreinte du NAS retenue sans confirmation à la première connexion (un non-développeur ne la vérifierait pas) ; elle est affichée. Une empreinte qui change est refusée, sauf case « J'ai réinstallé ou remplacé ce NAS » cochée.
- Le branchement rend la main dès que la clé et le dossier sont vérifiés ; la première copie (parfois longue) suit comme une sauvegarde ordinaire.
- Bouton « Arrêter la copie sur le NAS » ajouté.
- Seul l'administrateur qui a demandé l'export peut le télécharger.
- Pas de nouvelle cause pour la pastille rouge : une copie de nuit ratée l'allume déjà ; seul le texte de la page devient plus précis.
- L'export depuis la page n'arrête jamais l'application.
- Reconfirmation du mot de passe Octopus-ERP avant chaque branchement ou export.
