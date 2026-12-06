# Reconstruire un serveur perdu à partir du NAS (design)

Date : 2026-12-06. Statut : à valider par l'utilisateur.

## Intention

Chantier 2 sur 3 (voir `2026-12-05-copie-nas-design.md`). Depuis le chantier 1 (PR #131, `ops/nas-setup.sh`), chaque
sauvegarde est copiée la nuit sur le NAS du bureau. Mais si le serveur est perdu (panne disque, vol, incendie), rien ne
permet aujourd'hui de remettre ces copies sur une machine neuve : `install.sh --import` et `ops/import.sh` exigent un
**fichier d'export** fait sur l'ancien serveur, et `ops/restore.sh` ne sait lire ni un dépôt SFTP ni ses clés.

L'administrateur n'est pas développeur et devra le faire sous le stress d'une panne. But : une seule commande guidée,
en français, qui remet tout en place depuis le NAS et relance la copie nocturne.

## Objectifs

- Sur une machine neuve : l'installation habituelle avec `--depuis-nas` (ou la variable `TMS_FROM_NAS=1`), sans
  organisme ni administrateur créés (comme `--import`), puis la reprise depuis le NAS.
- Sur un serveur déjà installé (installation faite à part, ou relance après un échec) :
  `sudo /opt/tms/ops/nas-restore.sh`.
- Questions posées, dans cet ordre : adresse du NAS, port (22), utilisateur (`tms-backup`), dossier (`tms-backups`),
  code de sécurité du NAS à confirmer (o/n), mot de passe de l'utilisateur du NAS (**une fois**, pour déposer la clé
  du nouveau serveur), puis le **mot de passe des sauvegardes** de l'ancien serveur (`RESTIC_PASSWORD`, saisi une
  fois, jamais affiché).
- Liste des sauvegardes trouvées sur le NAS, la plus récente en premier : numéro, date et heure de Paris, version
  (étiquette `version:…`), étiquette (`manuel`, `pre-update-…`). 20 au plus ; « Laquelle remettre ? [1] ».
- Puis le même enchaînement que l'import : contrôle de version (une sauvegarde plus récente que la version installée
  est refusée avec la commande de mise à jour à lancer), sauvegarde de sécurité `pre-import` de l'état actuel,
  `restore.sh --with-app-key` sur le dépôt du NAS, `migrate.sh`, organisme par défaut, `/health`, récapitulatif de
  contrôle (organismes, utilisateurs, entreprises, personnes, sessions, fichiers).
- Question posée **avant** toute restauration, juste après les réglages du NAS : « Ce serveur remplace-t-il
  l'ancien ? (o/n) ».
  - **Oui** : le nouveau serveur reprend le mot de passe des sauvegardes de l'ancien (le mot de passe noté par
    l'utilisateur reste le bon) et `RESTIC_REMOTE_*` sont écrits à la fin : la copie nocturne reprend dans le **même
    dossier du NAS**, l'historique est gardé.
  - **Non** (exercice sur une machine de test) : aucune copie vers le NAS n'est activée, le dépôt du NAS n'est que
    lu, `worker` et `scheduler` ne sont pas démarrés (voir anti-objectifs), message « Exercice réussi ».
- Guide dans `tms/docs/install.md` : « Reconstruire le serveur depuis le NAS » (ce qu'il faut avoir sous la main,
  la commande, lire le récapitulatif) et « Exercice de reconstruction » (une fois par an, sur une machine de test).
  Rappel dans `admin.md` § 17.

## Non-objectifs

- Récupérer un seul élément effacé (chantier 3).
- Reconstruire depuis un dépôt S3 ou un autre emplacement que SFTP (reste possible à la main).
- Écran dans l'application (l'application ne détient aucun secret de sauvegarde).
- Récupérer le mot de passe des sauvegardes s'il est perdu : impossible par construction (chiffrement restic). Le
  guide le dit en tête.

## Anti-objectifs

- Une machine d'exercice qui enverrait de vrais e-mails (convocations, relances, rappels de la veille) ou
  synchroniserait Outlook avec les données réelles : en exercice, `worker` et `scheduler` restent arrêtés.
- Une machine d'exercice qui copierait ou ferait le ménage (`forget --prune`) dans le dépôt du NAS, à côté du vrai
  serveur : en exercice, le dépôt du NAS n'est **que lu**.
- Mot de passe du NAS ou des sauvegardes passé en argument, affiché ou écrit dans un journal ; clé privée affichée.
- Écraser des données sans sauvegarde de sécurité, ou laisser le serveur à moitié restauré sans dire quoi faire.

## Contraintes

- Bash, `ops/lib.sh`, shellcheck propre, tests bats (docker, ssh, sftp simulés comme dans `nas-setup.bats` et
  `import.bats`).
- Réutiliser le chantier 1 : les fonctions de `nas-setup.sh` (questions, clé dédiée, empreinte, dépôt de clé,
  vérification par clé) sont déplacées dans une bibliothèque commune (`ops/nas-lib.sh`) sourcée par les deux scripts ;
  `nas-setup.sh` garde son comportement (ses 17 tests passent sans changement).
- Réutiliser l'import : la suite « restauration → migrations → organisme par défaut → récapitulatif » de
  `import.sh` est partagée (fonction dans `lib.sh` ou script commun) plutôt que recopiée.
- `restore.sh` apprend à lire un dépôt SFTP : quand `TMS_RESTORE_REPOSITORY` commence par `sftp:`, il exige
  `TMS_RESTORE_SSH_KEY` et `TMS_RESTORE_SSH_KNOWN_HOSTS` et les monte en lecture seule exactement comme
  `restic_remote_copy` (`/run/tms/ssh_key`, `/run/tms/known_hosts`, `StrictHostKeyChecking=yes`, `BatchMode=yes`).
- `nas-restore.sh` et `nas-lib.sh` ajoutés au paquet de publication (`files.txt`, fichiers facultatifs après
  `release.env`, comme `nas-setup.sh`) ; `install.sh` doit les trouver dans le paquet.
- Messages en français, sans jargon.

## Approches envisagées

- **A. Installation guidée `--depuis-nas`** (retenue par l'utilisateur) : une commande, les questions une par une,
  tout le reste automatique, copie nocturne relancée.
- B. Rapatrier d'abord tout le dossier du NAS sur le serveur, puis importer : plus simple à coder, mais télécharge
  tout l'historique avant de commencer et demande plus de manipulations. Écartée.
- C. Guide seul : une quinzaine de commandes techniques à taper en pleine panne. Écartée.

## Décisions de l'utilisateur

- Scénario traité en premier : la perte du serveur. Approche A.

## Choix laissés au développeur (et pris ici)

- **Mot de passe des sauvegardes** (« Oui ») : le dépôt local existe peut-être déjà avec le mot de passe généré par
  l'installation (la sauvegarde de sécurité `pre-import` le crée au besoin). Avant la sauvegarde de sécurité, l'ancien
  mot de passe est **ajouté** au dépôt local (`restic key add`), puis écrit dans `.env` (`RESTIC_PASSWORD`), puis
  la clé générée est retirée (`restic key remove`, échec non bloquant). La sauvegarde de sécurité reste lisible, la
  commande de retour arrière affichée reste juste, et une relance trouve un dépôt déjà ouvert par l'ancien mot de
  passe (étape sautée). En exercice, le mot de passe généré est gardé. Plus simple que deux mots de passe
  (`RESTIC_REMOTE_PASSWORD`) et ce que l'utilisateur a noté reste valable.
- **Sauvegarde de sécurité** : toujours faite **sans** copie vers le NAS (`RESTIC_REMOTE_REPOSITORY` vidé pour cet
  appel), même si `.env` la règle déjà (relance après un « Oui ») : jamais d'écriture ni de ménage sur le NAS avant la
  fin de la reprise.
- **Exercice sur le vrai serveur** : si `.env` règle déjà une copie vers le NAS, « Non » est refusé (« Ce serveur
  copie déjà sur le NAS : c'est sans doute le serveur en service. Faites l'exercice sur une autre machine. »).
- **`worker` et `scheduler` en exercice** : la suite partagée reçoit la liste des services à ne pas démarrer ;
  `restore.sh` et `migrate.sh` ne relancent que les autres (au lieu de `compose up -d --wait` de tous). À la fin,
  `docker update --restart=no` sur ces deux conteneurs pour qu'un redémarrage de la machine ne les relance pas.
  Limite assumée et écrite dans le guide : une mise à jour (`update.sh`) ou un `docker compose up -d` à la main les
  relancerait ; la machine d'exercice s'efface après l'exercice.
- **Lecture du NAS sans verrou** (`--no-lock` pour `snapshots`, `dump`, `restore`) : un exercice ou une reprise
  interrompus ne laissent pas de verrou qui bloquerait la copie nocturne du vrai serveur.
- **Vérification du mot de passe** avant de lister : un code 12 de restic = « Mot de passe des sauvegardes
  incorrect », deux nouveaux essais avant d'abandonner.
- **Pas de `restic check --read-data`** sur le NAS (lecture de tout l'historique, trop long) : `restic restore`
  vérifie déjà chaque morceau qu'il lit.
- **Liste lue par `restic snapshots --json --host tms`** sur le dépôt du NAS ; version prise dans l'étiquette
  `version:…` (sinon « inconnue », le contrôle de version se fait alors sur `meta.env` du snapshot choisi, comme
  `import.sh`).
- **Ordre dans `install.sh --depuis-nas`** : les questions du NAS viennent **après** l'installation de base (Docker,
  images, `.env`), pour que les outils et le paquet soient là ; si la reprise échoue, l'installation reste faite et
  le message donne la commande à relancer (`sudo /opt/tms/ops/nas-restore.sh`), comme `--import`.
- **Clé SSH** : le nouveau serveur crée sa propre clé `tms_nas` et l'ajoute sur le NAS ; la clé de l'ancien serveur
  reste dans `authorized_keys` du NAS (le guide dit comment la retirer avec File Station une fois la reconstruction
  confirmée).
- **Nom d'hôte restic** : le nouveau serveur sauvegarde lui aussi sous `--host tms` ; ses copies rejoignent celles de
  l'ancien dans la même rétention (14 jours, 8 semaines, 12 mois).
- **Fin de l'exercice** : le guide dit de réinstaller ou d'effacer la machine de test ; le script n'efface rien.
