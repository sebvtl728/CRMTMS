# Les utilisateurs

**À quoi ça sert** : créer les comptes de vos collègues par invitation, leur donner un rôle, et désactiver un compte quand une personne quitte l'organisme.

## Inviter un utilisateur

1. Dans le menu, ouvrez **Utilisateurs** (rubrique **Admin · Organisme**).
2. Cliquez sur **Inviter un utilisateur**.
3. Renseignez le **Nom complet**, l'**Adresse e-mail** et le **Rôle**, puis cliquez sur **Envoyer l'invitation**.

![Inviter un utilisateur](capture:administration-inviter)

La personne reçoit un e-mail avec un lien d'activation, valable 24 heures et utilisable une seule fois. L'invitation apparaît dans **Invitations en attente**, avec sa date d'expiration. Vous pouvez la **Renvoyer** (un nouveau lien remplace l'ancien) ou la **Révoquer**.

> **Bon à savoir** : si l'e-mail ne peut pas partir, l'invitation est quand même créée et son lien s'affiche une seule fois à l'écran. Cliquez sur **Copier le lien** et transmettez-le vous-même, à la seule personne invitée.

## Gérer les comptes

La liste montre, pour chaque compte, son rôle, son **Statut** (**Actif**, **En attente d'activation** ou **Désactivé**), si la double authentification est activée et la date de sa dernière connexion.

![La liste des utilisateurs](capture:administration-utilisateurs)

- Pour changer de rôle, choisissez le nouveau rôle dans la colonne **Rôle**. Le changement s'applique aussitôt ; la personne est déconnectée de ses autres sessions pour que ses nouveaux droits s'appliquent.
- **Désactiver** (avec confirmation) : la personne ne peut plus se connecter et ses sessions sont fermées. Son historique est conservé. **Réactiver** lui rend l'accès.
- DAS suivis (quand un droit de la personne est limité à « Ses DAS », c'est-à-dire aux domaines d'activité stratégiques, les grands domaines de formation dont elle s'occupe) : cliquez sur le bouton de la colonne **DAS suivis**, cochez les DAS de la personne, puis **Enregistrer**. Elle ne voit alors que ce qui concerne ces DAS ; sans DAS suivi, elle ne voit rien pour ces droits.
- **Envoyer la documentation** envoie à la personne le lien vers sa documentation (voir « Transmettre la documentation »).

> **Bon à savoir** : vous ne pouvez pas désactiver votre propre compte, et il reste toujours au moins un administrateur actif : Octopus-ERP refuse sinon, avec un message. Une adresse qui a déjà un compte actif ne peut pas être invitée une seconde fois.
