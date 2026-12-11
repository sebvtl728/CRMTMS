# Les rôles et les droits

**À quoi ça sert** : décider de ce que chaque rôle peut faire dans votre organisme, jusqu'où porte chacun de ses droits, et créer vos propres rôles.

## Modifier les droits d'un rôle

1. Dans le menu, ouvrez **Rôles et droits** (rubrique **Admin · Organisme**).
2. Le tableau croise les rôles (en colonnes) et les droits (en lignes, regroupés par thème). Sous chaque droit, une phrase explique ce qu'il permet.
3. Cochez ou décochez une case : elle est enregistrée aussitôt. Les utilisateurs du rôle ont leurs nouveaux droits dès leur page suivante, sans être déconnectés.
4. Pour un droit à périmètre, choisissez dans la liste à côté de la case jusqu'où il porte :
   - **Ses fiches** : ce dont l'utilisateur est responsable ou qu'il a créé ;
   - **Ses DAS** : ce qui concerne les domaines d'activité stratégiques (DAS) qu'il suit, c'est-à-dire les grands domaines de formation de l'organisme dont il s'occupe (à choisir sur l'écran **Utilisateurs**) ;
   - **Tout l'organisme** ;
   - **Ses séances**, pour quelques droits du planning : les séances qu'il anime.

![Le tableau des rôles et des droits](capture:administration-roles)

Exemple : le droit **Valider les formateurs externes** (thème **Formateurs et salles**) n'est donné qu'à l'administrateur par défaut ; cochez-le sur un autre rôle pour que ses utilisateurs reçoivent aussi les demandes de validation des formateurs indépendants (voir **Valider les formateurs externes**).

Une case surlignée diffère des droits ou du périmètre par défaut du rôle ; le menu en tête de la colonne du rôle propose **Revenir aux droits par défaut**.

## Créer, renommer ou supprimer un rôle

1. Cliquez sur **Nouveau rôle**.
2. Saisissez son **Libellé**, choisissez dans **Partir des droits de** un rôle existant à recopier (ou **Aucun droit**), et laissez cochée **Double authentification obligatoire** si le rôle donne accès à des données sensibles.
3. Cliquez sur **Créer le rôle**. Il est aussitôt proposé à l'invitation et au changement de rôle des utilisateurs.

Le menu en tête de chaque colonne propose aussi **Renommer** et, pour un rôle que vous avez créé, **Supprimer** : un rôle ne se supprime pas tant qu'un utilisateur, même désactivé, ou une invitation en cours le porte (attribuez-leur d'abord un autre rôle). L'interrupteur **Double authentification obligatoire** de chaque colonne impose la double authentification aux utilisateurs du rôle dès leur page suivante.

> **Bon à savoir** : certains droits restent réservés au rôle **Administrateur de l'organisme** et ne se donnent à aucun autre rôle (gérer les utilisateurs, les rôles et les connecteurs) : qui les détiendrait pourrait s'accorder tous les droits. Ce rôle garde toujours tous les droits et ne se modifie pas. Le rôle **Admin (bureau)**, lui, se règle comme les autres : il ne reçoit jamais ces droits réservés. Chaque changement de droit est inscrit au journal d'audit.
