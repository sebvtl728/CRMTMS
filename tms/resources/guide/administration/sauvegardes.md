# Les sauvegardes

**À quoi ça sert** : Octopus-ERP fait une copie complète de vos données chaque nuit. L'écran **Sauvegardes** (rubrique **Admin · Technique et sécurité**) permet de vérifier que tout va bien, de copier ces sauvegardes sur un NAS et de préparer un export pour changer de serveur. Cette page explique aussi comment récupérer des données.

## Lire l'écran

- **Dernière sauvegarde** : date, résultat, taille, version et ligne **Copie hors site**.
- **Copie sur le NAS** : quand elle est réglée, l'adresse du NAS, son dossier et la date de la **dernière copie réussie**. Si la dernière copie a échoué, la date de cet essai s'affiche aussi.
- **Sauvegardes disponibles** : les sauvegardes que le serveur garde (14 derniers jours, puis une par semaine pendant 8 semaines, puis une par mois pendant 12 mois), chacune avec son identifiant.

Un **point rouge** sur l'entrée **Sauvegardes** du menu signale un problème : la dernière sauvegarde a échoué, date de plus de 36 heures ou est inconnue. Ouvrez l'écran pour lire le message.

## Sauvegarder maintenant

Cliquez sur **Sauvegarder maintenant**, par exemple avant une grosse opération (import, fusion en série). Le bouton indique « Sauvegarde demandée… » puis « Sauvegarde en cours… », et l'écran se met à jour seul jusqu'au résultat. Si le NAS est branché, la copie suit aussitôt.

## Brancher le NAS

Une sauvegarde qui reste sur le serveur disparaît avec lui. Brancher un NAS la copie ailleurs chaque nuit, sans rien faire.

**1. Préparer le NAS** (une seule fois). Sur un **Synology**, dans le Panneau de configuration :

1. **Services de fichiers › FTP** : cochez **Activer le service SFTP**.
2. **Utilisateur et groupe › Avancé** : cochez **Activer le service Accueil de l'utilisateur**.
3. **Dossier partagé** : créez le dossier **tms-backups**.
4. **Utilisateur et groupe** : créez l'utilisateur **tms-backup**, avec un mot de passe solide, en lecture/écriture sur **tms-backups** seulement, sans accès aux autres dossiers. Dans l'onglet **Applications**, laissez-lui **SFTP**.
5. Notez l'adresse IP du NAS (**Réseau**).

**2. Brancher depuis Octopus-ERP** : dans la section **Copie sur le NAS**, confirmez votre mot de passe Octopus-ERP, saisissez l'adresse du NAS, l'utilisateur **tms-backup**, le dossier **tms-backups** et le mot de passe de **tms-backup**, puis **Brancher le NAS**. Ce mot de passe sert une seule fois et n'est gardé nulle part. Le résultat s'affiche en moins d'une minute, puis la première copie démarre.

**Si un message d'erreur s'affiche :**

- le NAS ne répond pas : adresse fausse, NAS éteint ou SFTP non activé (étape 1) ;
- connexion impossible : mot de passe de **tms-backup** faux, SFTP non autorisé pour cet utilisateur ou service « Accueil de l'utilisateur » non activé (étape 2) ;
- clé refusée : le dossier personnel de **tms-backup** (**homes/tms-backup**) est modifiable par d'autres utilisateurs. Dans File Station, ouvrez ses **Propriétés › Permissions** et ne laissez l'accès qu'à **tms-backup** ;
- dossier introuvable : créez **tms-backups** ou donnez la lecture/écriture à **tms-backup** (étapes 3 et 4).

**Arrêter la copie sur le NAS** retire le réglage ; les copies déjà faites restent sur le NAS.

> **Bon à savoir** : la personne qui gère le serveur peut aussi brancher le NAS en ligne de commande (`sudo /opt/tms/ops/nas-setup.sh`). L'écran affiche le résultat de la même façon.

## Une deuxième copie hors du bureau

Si le NAS est dans les mêmes locaux que le serveur, un incendie ou un vol emporterait les deux. Demandez au NAS d'envoyer le dossier **tms-backups** vers un stockage en ligne : **Hyper Backup** sur un Synology (vers Synology C2 ou un autre service). Les sauvegardes sont déjà chiffrées : le fournisseur ne peut pas les lire. Une fois par trimestre, vérifiez dans Hyper Backup que cette tâche réussit.

## Préparer un export pour changer de serveur

Dans **Exporter pour déménager**, choisissez un mot de passe (12 caractères minimum), puis **Préparer l'export**. La préparation peut prendre du temps sur une grosse base. Quand l'export est prêt, **Télécharger** l'enregistre sur votre ordinateur. Il reste disponible 24 heures, et seule la personne qui l'a demandé peut le télécharger.

Sans ce mot de passe, l'export est illisible : notez-le en lieu sûr. La personne qui gère le nouveau serveur en a besoin pour l'importer.

## Récupérer des données

Choisissez le moyen le plus léger :

1. **Une fiche, une session, un dossier supprimé par erreur** : passez par la **Corbeille** (rubrique Administration). Rien d'autre n'est touché.
2. **Revenir à l'état d'une date** (erreur grave, import raté) : notez l'identifiant de la sauvegarde voulue dans **Sauvegardes disponibles**, puis demandez à la personne qui gère le serveur de lancer `sudo /opt/tms/ops/restore.sh <identifiant>`. **Tout ce qui a été saisi depuis cette sauvegarde est perdu**, pour tous les utilisateurs : faites d'abord **Sauvegarder maintenant**, et prévenez vos collègues.
3. **Serveur perdu** (panne, vol, incendie) : sur une machine neuve, l'installation avec l'option `--depuis-nas` remet la dernière copie du NAS (`sudo /opt/tms/ops/nas-restore.sh` sur un serveur déjà installé). Les comptes et les mots de passe sont repris.

> **Important** : sans le **mot de passe des sauvegardes** du serveur, aucune sauvegarde n'est lisible, même sur le NAS. Demandez à la personne qui gère le serveur de le noter dans un gestionnaire de mots de passe, sur un autre appareil que le serveur.

## Une fois par an : l'exercice

Une sauvegarde qu'on n'a jamais essayé de remettre n'est pas une sauvegarde sûre. Une fois par an, faites remettre la dernière copie du NAS sur une machine de test (jamais sur le serveur en service), puis comparez le récapitulatif affiché aux chiffres du serveur. La marche à suivre est dans le guide d'installation, section « Exercice de reconstruction ».
