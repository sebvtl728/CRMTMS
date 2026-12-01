# Valider une facture et vérifier l'intégrité

**À quoi ça sert** : rendre une facture ou un avoir définitif : il reçoit son numéro officiel, son contenu est figé et son PDF archivé.

## Valider

1. Ouvrez le brouillon et relisez-le avec **Aperçu PDF**.
2. Cliquez sur **Valider la facture** (ou **Valider l'avoir**), puis confirmez.

![Valider une facture](capture:facturation-valider)

La pièce reçoit un numéro qui se suit sans trou (par exemple F-2026-00001, AV-2026-00001 pour un avoir) et son échéance. Elle ne se modifie plus et ne se supprime jamais : une erreur se corrige par un avoir. Quand tout le dossier est facturé, il passe à l'état « Facturé ».

La validation est refusée, avec la raison, si le montant dû a changé depuis la préparation (cliquez sur **Recalculer** dans le brouillon), si le numéro de prise en charge d'un financeur manque, ou si le total n'est pas positif (pour diminuer ce qui est facturé, faites un avoir).

## Vérifier l'intégrité

Dans **Finance** › **Factures**, cliquez sur **Vérifier l'intégrité**. Octopus-ERP relit toutes les pièces validées et confirme qu'aucune n'a été modifiée ni remplacée depuis sa validation, ou indique la première pièce touchée.

> **Bon à savoir** : pour un particulier dont le dossier porte la date de signature du contrat (**Convention signée le**), aucune facture ne se valide avant la fin de ses 14 jours de rétractation. Sans cette date, un avertissement le rappelle sur le brouillon, mais la validation reste possible.
