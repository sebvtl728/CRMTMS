# Rapport du 1er décembre : livrets, étape 3 (livret entreprise sur le socle + zéro papier)

## En bref

- **PR #117** : https://github.com/sebvtl728/CRMTMS/pull/117 — CI **toute verte** (php, js, audit, shell, shell-integration), fusionnable. **Rien n'est publié** : dis-moi le numéro de version quand tu veux la sortir.
- La branche tourne sur le **8080** (migrations faites, front compilé, reprise des livrets locaux faite).
- Rappel : l'étape 2 (livret de stage) est publiée en **0.15.40** par la session principale.

## Ce qui a été fait

1. **Le livret d'apprentissage passe dans le livret de suivi commun** (Formation › Livrets et page Suivi d'un stagiaire) : sous-onglets **Centre · Entreprise · Visites · Grille** pour un alternant. Plus d'écran de livret dans Admissions : les anciennes adresses redirigent vers Formation › Livrets.
2. **Reprise des données existantes** (commande `tms:booklets:migrate`, lancée par la mise à jour, relançable sans risque) : pages du mois, signatures, visas, grille, visites, liens et envois automatiques. Testée sur ta base locale : 2 pages et 6 liens repris, deuxième passage = rien en double. Les anciennes tables restent en lecture seule (suppression à une version suivante).
3. **Les liens déjà envoyés continuent de marcher** (même adresse `livret/…`, même code demandé avant la mise à jour) ; **aucun e-mail automatique ne repart deux fois** après la mise à jour.
4. **Zéro papier (ta demande)** :
   - **Représentant légal en ligne** : pour un apprenti **mineur** (au dernier jour du mois), il reçoit son lien après la signature de l'apprenti et signe en ligne (code + dessin) ; puis le tuteur. Sans e-mail : le tuteur part quand même et une ligne « À traiter » apparaît. Rappels J+7 / J+14.
   - **Visites en entreprise signées sur place** sur l'écran du formateur (tuteur, et apprenti s'il est là). Une visite signée ne se modifie plus.
   - **PDF du livret d'apprentissage** : plus de lignes vierges ni de cases vides à remplir à la main ; chaque case dit « Signé en ligne / sur place / sur papier le … par … ».
   - « Signé sur papier » reste seulement en secours.
5. **Automatismes, Qualiopi, « À traiter »** : le lien du mois et ses rappels, les mesures Qualiopi (11 et 28) et la ligne « mois à viser » viennent du livret commun, avec les mêmes chiffres qu'avant.
6. **Droits** : l'ancien droit « Livret d'apprentissage » disparaît ; chaque rôle qui l'avait garde l'accès par « Suivre les livrets », avec le même périmètre.
7. **RGPD** : anonymisation (y compris représentant légal et visites), fusion de fiches (les pages sont fusionnées, plus supprimées), export, purge des candidatures refusées à 2 ans.

Une relecture complète a trouvé 1 problème important (la case « Livret de suivi » non cochée quand un dossier est créé depuis une candidature : partie centre bloquée) et 7 mineurs ; l'important et 6 mineurs sont corrigés avec tests.

## Mes décisions (à revoir si besoin)

- **Représentant légal** : il signe seulement si l'apprenti est mineur à la fin du mois (date de naissance de la fiche) ; sans date de naissance, dès qu'un représentant est renseigné.
- **Contrat sans dossier** : le livret s'ouvre à la création du dossier (déjà prévu dans la conception) ; les saisies d'avant sont reprises à ce moment-là.
- **Dossier mis à la corbeille puis remplacé** : les pages déjà reprises restent sur l'ancien dossier (lisibles s'il est restauré). Limite connue, documentée.
- **Onglet Visites** : seulement pour les alternants (pas pour le stage).
- **Une visite signée** ne se supprime plus non plus.
- **Export RGPD de l'apprenti** : le nom du représentant légal y figure, pas son e-mail.

## Points ouverts (mineurs)

- Un mois saisi hors d'un contrat raccourci se vise, mais le bouton « Saisir les observations du tuteur » y reste affiché et répond une erreur (cas rare ; à masquer).
- L'automatisme réserve un envoi avant de l'envoyer (même schéma que les autres automatismes) : une erreur inattendue en plein envoi peut empêcher ce lien de repartir automatiquement. À traiter pour tous les automatismes d'un coup.
- Étape 4 « Mes apprenants » du formateur : pas commencée (conception séparée prévue).

## Pour tester sur le 8080

Kaoutar EL JAID (S-2026-0008) › Suivi › Livret › **Entreprise** : novembre 2026 repris avec ses saisies, le visa et les deux signatures ; décembre prêt à envoyer ; onglet **Visites**.

## Après publication sur le serveur

`sudo /opt/tms/ops/update.sh` (migrations, droits, puis reprise automatique des livrets).
