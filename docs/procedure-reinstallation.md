# Réinstaller Octopus-ERP avec la dernière sauvegarde

Cette procédure remet Octopus-ERP sur une **machine neuve** avec la dernière sauvegarde copiée sur le NAS : fiches,
dossiers, fichiers déposés, comptes, mots de passe et doubles authentifications.

Si le serveur fonctionne et que vous voulez seulement revenir à une sauvegarde, allez directement à l'**annexe A**.

> **Sans le mot de passe des sauvegardes de l'ancien serveur (`RESTIC_PASSWORD`), rien n'est récupérable.**
> Vérifiez que vous l'avez avant de commencer.

## 1. Ce qu'il faut préparer

| À avoir sous la main | Votre valeur |
|---|---|
| Nom de domaine de l'application, sans `https://` | |
| E-mail de l'administrateur | |
| Adresse IP du NAS | |
| Port SFTP du NAS (22 en général) | |
| Utilisateur du NAS (`tms-backup` par défaut) | |
| Dossier partagé du NAS (`tms-backups` par défaut) | |
| Mot de passe de cet utilisateur du NAS | dans votre gestionnaire de mots de passe |
| Mot de passe des sauvegardes (`RESTIC_PASSWORD`) | dans votre gestionnaire de mots de passe |

N'écrivez aucun mot de passe dans ce document.

## 2. Si l'ancien serveur répond encore

Passez à l'étape 3 s'il est perdu : vous repartirez de la dernière copie faite sur le NAS, la nuit précédente en
général.

1. Prévenez les utilisateurs : ce qui est saisi après la sauvegarde sera perdu.

2. Dans l'ancien serveur, en root, affichez le mot de passe des sauvegardes et notez-le dans votre gestionnaire de mots
   de passe :

   ```bash
   grep '^RESTIC_PASSWORD=' /opt/tms/.env
   ```

3. Notez aussi les réglages qui ne sont **pas** dans la sauvegarde (certificat, messagerie du serveur, adresse
   d'alerte). La ligne `MAIL_PASSWORD` est un mot de passe : même précaution.

   ```bash
   grep -E '^(TMS_TLS|TMS_ALERT_EMAIL|MAIL_)' /opt/tms/.env
   ```

4. Faites une dernière sauvegarde :

   ```bash
   /opt/tms/ops/backup.sh --tag manuel
   ```

5. Dans Administration › Sauvegardes, vérifiez que cette sauvegarde apparaît **et** que la copie hors site est réussie,
   à la même heure.

6. Éteignez l'ancien serveur et empêchez-le de redémarrer seul. Deux serveurs allumés enverraient les e-mails en
   double. Sur le nœud Proxmox (remplacez `<CTID>` par son numéro) :

   ```bash
   pct set <CTID> --onboot 0
   ```

   ```bash
   pct stop <CTID>
   ```

Ne supprimez pas l'ancien serveur : gardez-le éteint jusqu'à la fin des vérifications.

## 3. Créer la machine neuve

Il faut une machine **Debian 12 ou Ubuntu 24.04** vierge, sur le même réseau que le NAS : 2 cœurs, 4 Go de mémoire,
20 Go de disque au minimum (davantage si l'ancien serveur en utilisait plus).

Sur Proxmox, créez le conteneur **à la main** depuis l'interface. Le script `proxmox.sh` ne convient pas ici : il fait
une installation vide.

- Modèle Debian 12, conteneur **non privilégié**.
- Adresse IP fixe, différente de celle de l'ancien serveur.
- Options › Fonctionnalités : cochez **Imbrication** (`nesting`) et **keyctl**, nécessaires à Docker.
- Options › Démarrer au démarrage : oui.

Démarrez-le, puis entrez dedans depuis le nœud Proxmox :

```bash
pct enter <CTID>
```

Installez `curl`, absent d'un Debian neuf :

```bash
apt update && apt install -y curl ca-certificates
```

## 4. Lancer la réinstallation

En root sur la machine neuve. Remplacez le domaine et l'e-mail, et gardez la commande sur **une seule ligne**.

**Derrière un proxy** (Nginx Proxy Manager…) :

```bash
TMS_TLS=internal TMS_DOMAIN=tms.example.org TMS_ADMIN_EMAIL=admin@example.org bash -c "$(curl -fsSL https://github.com/sebvtl728/CRMTMS/releases/latest/download/install.sh)" install.sh --depuis-nas
```

**Serveur joint directement depuis Internet** (ports 80 et 443) :

```bash
TMS_DOMAIN=tms.example.org TMS_ADMIN_EMAIL=admin@example.org bash -c "$(curl -fsSL https://github.com/sebvtl728/CRMTMS/releases/latest/download/install.sh)" install.sh --depuis-nas
```

L'installation dure quelques minutes, puis les questions arrivent :

| Question | Réponse |
|---|---|
| Adresse du NAS | son adresse IP |
| Port SFTP du NAS | Entrée pour 22 |
| Utilisateur du NAS | Entrée pour `tms-backup`, sinon le vôtre |
| Dossier partagé du NAS | Entrée pour `tms-backups`, sinon le vôtre |
| Ce serveur remplace-t-il l'ancien ? | **`o`** (l'ancien doit être éteint) |
| Code de sécurité du NAS, « Continuer ? » | `o` si l'adresse est bien celle du NAS |
| Mot de passe de l'utilisateur du NAS | celui du NAS |
| Mot de passe des sauvegardes de l'ancien serveur | `RESTIC_PASSWORD` ; rien ne s'affiche pendant la saisie |
| Laquelle remettre ? | vérifiez la date de la ligne 1, puis **Entrée** : c'est la plus récente |

Répondre `n` à « remplace-t-il l'ancien ? » lance seulement un **exercice** : les envois automatiques restent arrêtés
et la copie sur le NAS n'est pas remise en place. Ne le choisissez pas pour une vraie réinstallation.

À la fin, « **Reconstruction terminée** » s'affiche avec le nombre d'utilisateurs, d'entreprises, de personnes, de
sessions et de fichiers. Gardez cet affichage pour l'étape 6.

## 5. Diriger le nom de domaine vers la machine neuve

Relevez son adresse IP :

```bash
hostname -I
```

**Avec Nginx Proxy Manager**, modifiez le « Proxy Host » du domaine :

- *Details* : schéma **https**, adresse IP de la machine neuve, port **443**, **Websockets Support** coché ;
- *SSL* : certificat Let's Encrypt, **Force SSL** coché ;
- *Advanced* (avec votre domaine) :

  ```nginx
  proxy_ssl_server_name on;
  proxy_ssl_name tms.example.org;
  ```

**Sans proxy** : modifiez l'enregistrement DNS du domaine (ou la redirection des ports 80 et 443 de la box) vers la
machine neuve.

## 6. Vérifier

- [ ] L'adresse `https://` de l'application s'ouvre sans avertissement.
- [ ] Vous vous connectez avec votre compte, votre mot de passe et votre double authentification habituels.
- [ ] Les nombres affichés à la fin de l'étape 4 correspondent à ce que vous connaissez.
- [ ] La dernière fiche saisie avant la sauvegarde est là, et un fichier joint s'ouvre.
- [ ] Administration › Connecteurs › votre messagerie : « Tester la connexion » réussit.
- [ ] Administration › Sauvegardes : cliquez sur « Sauvegarder maintenant ». La sauvegarde **et** la copie sur le NAS
      réussissent.

Remettez dans `/opt/tms/.env` les réglages notés à l'étape 2 (`MAIL_…`, `TMS_ALERT_EMAIL`), s'il y en avait. Puis
relancez l'application pour qu'elle les lise :

```bash
cd /opt/tms && docker compose -f compose.prod.yaml --env-file .env up -d
```

Vérifiez que la sauvegarde de nuit est programmée :

```bash
systemctl list-timers tms-backup.timer
```

## 7. Terminer

1. Le mot de passe des sauvegardes reste **celui de l'ancien serveur**. Vérifiez qu'il est bien noté ailleurs que sur
   le serveur.
2. Le lendemain, vérifiez dans Administration › Sauvegardes que la sauvegarde de la nuit et sa copie ont réussi.
3. Sur le NAS, ouvrez `homes/<utilisateur du NAS>/.ssh/authorized_keys`. Gardez la ligne affichée à la fin de
   l'étape 4 et supprimez celle de l'ancien serveur.
4. Après quelques semaines sans problème, supprimez l'ancien serveur.

## En cas de message d'erreur

| Message | Que faire |
|---|---|
| `curl: command not found` | `apt update && apt install -y curl ca-certificates`, puis relancez l'étape 4 |
| Installation existante détectée | Octopus-ERP est déjà installé ici. Si l'installation était allée au bout, lancez la commande de reprise ci-dessous |
| Le NAS … ne répond pas | Vérifiez l'adresse, le port, que le NAS est allumé et que SFTP est activé |
| Connexion au NAS impossible | Mot de passe du NAS faux, ou SFTP non autorisé pour cet utilisateur |
| Connexion au NAS impossible avec la clé | Synology : activez « Service Accueil de l'utilisateur » (Utilisateur et groupe › Avancé) ; le dossier personnel ne doit être modifiable que par cet utilisateur |
| Le dossier … n'existe pas sur le NAS | Nom du dossier faux, ou l'utilisateur n'y a pas accès en lecture et écriture |
| Mot de passe des sauvegardes incorrect | C'est `RESTIC_PASSWORD` de l'**ancien** serveur, pas le mot de passe du NAS ni celui d'un compte |
| Aucune sauvegarde Octopus-ERP dans le dossier | Mauvais dossier, ou la copie sur le NAS n'était pas réglée |
| Cette sauvegarde vient de la version X, plus récente | Lancez la mise à jour indiquée dans le message, puis la commande de reprise |
| Le domaine affiche une erreur 502 (NPM) | Vérifiez `https`, le port 443 et les deux lignes de l'onglet *Advanced* |

**Commande de reprise** : l'installation est gardée, inutile de la refaire. Après correction, elle repose seulement les
questions :

```bash
/opt/tms/ops/nas-restore.sh
```

Si la restauration s'est arrêtée en cours de route, le message affiche aussi la commande pour revenir à l'état d'avant.

## Annexe A : revenir à une sauvegarde sur le même serveur

À utiliser si le serveur fonctionne et que ses sauvegardes locales sont intactes. **Tout ce qui a été saisi depuis la
sauvegarde est perdu**, et l'application est arrêtée pendant l'opération.

> **Version 0.16.4 ou plus ancienne : ne lancez pas de nouvelle sauvegarde avant de restaurer.** Ces versions gardent une
> seule sauvegarde par jour, la dernière : une sauvegarde faite maintenant effacerait celle de cette nuit, sur le serveur
> et sur le NAS. Les versions suivantes gardent toutes les sauvegardes des 7 derniers jours. La version installée est
> affichée par `grep "^TMS_VERSION=" /opt/tms/.env`.

1. Pour pouvoir revenir en arrière, faites d'abord un **instantané du conteneur ou de la machine** dans Proxmox
   (Instantanés › Prendre un instantané), ou une sauvegarde Proxmox si le stockage ne permet pas les instantanés.

   Après la 0.16.4, vous pouvez à la place faire une sauvegarde d'Octopus-ERP, si celle que vous voulez remettre a
   **moins de 7 jours** (une plus ancienne pourrait être effacée à ce moment-là) :

   ```bash
   /opt/tms/ops/backup.sh --tag manuel
   ```

2. Relevez l'identifiant de la sauvegarde voulue dans Administration › Sauvegardes, « Sauvegardes disponibles » : il est
   affiché à côté de la date.

3. Restaurez-la, en root sur le serveur :

   ```bash
   /opt/tms/ops/restore.sh <identifiant>
   ```

Si cette sauvegarde vient d'une version plus ancienne de l'application, mettez la base à jour ensuite :

```bash
/opt/tms/ops/after-restore.sh
```

## Annexe B : s'entraîner sans risque

Une fois par an, suivez les étapes 3 et 4 sur une machine de test, avec un domaine de test, **sans toucher à l'ancien
serveur**, et répondez **`n`** à « Ce serveur remplace-t-il l'ancien ? ». Rien n'est envoyé aux stagiaires. Ne mettez pas
cette machine à jour et n'y lancez pas `docker compose up` : les envois repartiraient. Effacez-la ensuite, puis retirez
du NAS la ligne de clé affichée à la fin.

Guide technique complet : [`tms/docs/install.md`](../tms/docs/install.md).
