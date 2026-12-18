# Les rôles et les droits

**À quoi ça sert** : décider de ce que chaque rôle peut faire dans votre organisme, jusqu'où porte chacun de ses droits, et créer vos propres rôles.

## Modifier les droits d'un rôle

1. Dans le menu, ouvrez **Rôles et droits** (rubrique **Admin · Organisme**).
2. Choisissez le rôle dans la liste de gauche. Sous chaque nom, la liste rappelle les modules que le rôle utilise.
3. Les droits du rôle sont rangés en cinq modules : **CRM**, **Formations**, **Finances**, **Qualité** et **Admin**. Ouvrez un module pour voir ses droits, rangés par thème ; sous chaque droit, une phrase explique ce qu'il permet.
4. Cochez ou décochez une case : elle est enregistrée aussitôt. Les utilisateurs du rôle ont leurs nouveaux droits dès leur page suivante, sans être déconnectés.
5. Pour un droit à périmètre, choisissez dans la liste à droite de la case jusqu'où il porte :
   - **Ses fiches** : ce dont l'utilisateur est responsable ou qu'il a créé ;
   - **Ses DAS** : ce qui concerne les domaines d'activité stratégiques (DAS) qu'il suit, c'est-à-dire les grands domaines de formation de l'organisme dont il s'occupe (à choisir sur l'écran **Utilisateurs**) ;
   - **Tout l'organisme** ;
   - **Ses séances**, pour quelques droits du planning et pour les résultats des questionnaires : les séances qu'il anime.

![L'écran des rôles et des droits](capture:administration-roles)

Certains droits en demandent un autre : par exemple **Scanner les pièces d'identité** demande **Consulter les infos collectives**. Cocher le premier coche aussi le second ; décocher **Consulter les infos collectives** retire aussi les droits qui en dépendent. Le message en haut de l'écran le précise.

Exemple : le droit **Valider les formateurs externes** (module **Formations**, thème **Formateurs et salles**) n'est donné qu'à l'administrateur par défaut ; cochez-le sur un autre rôle pour que ses utilisateurs reçoivent aussi les demandes de validation des formateurs indépendants (voir **Valider les formateurs externes**).

« Modifié » signale un droit ou un périmètre qui diffère du défaut du rôle ; le menu à côté du nom du rôle propose **Revenir aux droits par défaut**.

## Activer ou désactiver un module

L'interrupteur à gauche de chaque module accorde ou retire d'un coup tous ses droits :

- **activer** donne tous les droits du module, chacun avec son périmètre habituel (pour un rôle que vous avez créé : **Ses DAS**) ; un droit déjà accordé garde son périmètre ;
- **désactiver** demande une confirmation, puis retire tous les droits du module.

Un module actif apparaît dans le menu des utilisateurs du rôle. Réglez ensuite les cases du module pour n'y garder que ce que le rôle doit faire.

## Créer, renommer ou supprimer un rôle

1. Cliquez sur **Nouveau rôle**, sous la liste des rôles.
2. Saisissez son **Libellé**, choisissez dans **Partir des droits de** un rôle existant à recopier (ou **Aucun droit**), et laissez cochée **Double authentification obligatoire** si le rôle donne accès à des données sensibles.
3. Cliquez sur **Créer le rôle**. Il est aussitôt proposé à l'invitation et au changement de rôle des utilisateurs.

Le menu à côté du nom du rôle propose aussi **Renommer** et, pour un rôle que vous avez créé, **Supprimer** : un rôle ne se supprime pas tant qu'un utilisateur, même désactivé, ou une invitation en cours le porte (attribuez-leur d'abord un autre rôle). L'interrupteur **Double authentification obligatoire** impose la double authentification aux utilisateurs du rôle dès leur page suivante.

> **Bon à savoir** : certains droits restent réservés au rôle **Administrateur de l'organisme** et ne se donnent à aucun autre rôle (gérer les utilisateurs, les rôles et les connecteurs) : qui les détiendrait pourrait s'accorder tous les droits. Ce rôle garde toujours tous les droits et ne se modifie pas. Le rôle **Admin (bureau)**, lui, se règle comme les autres : il ne reçoit jamais ces droits réservés. Chaque changement de droit est inscrit au journal d'audit.
