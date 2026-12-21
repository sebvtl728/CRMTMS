# Préparer, envoyer et relancer un devis

**À quoi ça sert** : rédiger une proposition commerciale à partir d'une opportunité, l'envoyer au client par e-mail avec son PDF, puis le relancer si la réponse tarde.

## Préparer le brouillon

1. Ouvrez l'opportunité, puis dans la section **Devis**, cliquez sur **Nouveau devis**. Le formulaire reprend le client, les formations et le DAS (grand domaine de formation) de l'opportunité.
2. Vérifiez la **Société émettrice** (elle donne le numéro du devis), le **Destinataire**, la **Date du devis**, **Valable jusqu'au**, le **Financement envisagé** (OPCO, CPF…) et les **Mentions particulières**. Dans **Bénéficiaires**, indiquez si vous le souhaitez les personnes formées : elles s'impriment sous l'objet du devis (un particulier est proposé d'office).
3. Dans **Lignes**, chaque formation a sa ligne : **Libellé**, **Quantité**, **Unité**, **Prix unitaire HT (€)**, **Remise (%)** et **TVA**. **Ajouter une ligne** ajoute une ligne : choisissez dans **Formation du catalogue** une formation, ou **Ligne libre (frais, prestation…)**. Les totaux HT et TTC se calculent pendant la saisie. Pour une formation, indiquez si vous le souhaitez **Début de session** et **Fin de session** : le PDF imprime « Session du 12/01/2027 au 14/01/2027 » sous le libellé (« Session le … » pour une seule journée). Si la session existe déjà, choisissez-la plutôt dans **Session** : ses dates se remplissent et son planning est joint au devis. La fin ne peut pas précéder le début. Sous une formation qui a des modules, le bloc **Modules** liste tous ses modules : saisissez si vous le souhaitez les **heures** de chaque module pour ce devis (l'indication grise « Catalogue : 7 h » rappelle la durée du catalogue, qui n'est jamais reprise ni modifiée). Le PDF liste les modules cochés sous la ligne, avec seulement les heures saisies et leur total. **Décochez** un module pour ne l'afficher ni dans le tableau du devis, ni dans le programme joint (**Tout afficher** et **Tout masquer** règlent la ligne d'un coup) : ses heures restent comptées dans le total. Ni les heures ni les cases ne changent la quantité ou le prix de la ligne. Si la fiche de la formation porte un code **RNCP** ou **RS**, il s'imprime sous le libellé (« Certification : RNCP38430 - Commis de cuisine »).
4. Cliquez sur **Enregistrer le brouillon**. Le devis reçoit son numéro (par exemple CF-2026-0001).

![Le formulaire d'un devis](capture:devis-formulaire)

Le PDF indique aussi qui a établi le devis : le nom et l'adresse e-mail de l'utilisateur qui l'a créé (**Devis établi par**), pour que le client sache à qui répondre.

Tant qu'il est brouillon, le devis se modifie (**Modifier**) et se relit avec **Aperçu PDF**. Une fois envoyé, il ne se modifie plus.

Quand le devis comporte des formations du catalogue, le PDF (aperçu, PDF envoyé et joint à l'e-mail) réunit dans cet ordre : le devis, puis le **programme** de chaque formation (une seule fois par formation, dans l'ordre des lignes), **sans aucune durée** (ni durée de la formation, ni répartition, ni heures des modules : seules comptent les heures saisies dans le devis), puis le **planning prévisionnel** de chaque session choisie (dates, horaires, modules et lieux, sans le nom des formateurs), puis les **Conditions générales de vente** avec le cachet. La signature en ligne (« Bon pour accord ») garde ce document complet. Un devis sans formation reste un seul document, comme avant.

Une formation sans tarif est signalée : indiquez vous-même le prix de la ligne. Si la société émettrice est exonérée de TVA, toutes les lignes sont à 0 % et la mention légale s'imprime sur le devis.

> **Bon à savoir** : le planning du brouillon suit la session ; à l'envoi, il est figé avec le devis. Une session sans séance planifiée n'ajoute rien. Si la session est annulée, choisissez-en une autre pour pouvoir envoyer le devis.

## Envoyer le devis

1. Sur la page du devis, cliquez sur **Envoyer**.
2. Vérifiez le **Destinataire** (prérempli), ajoutez au besoin des adresses en **Copie (5 adresses au plus)**, relisez l'**Objet** et le **Message**.
3. Laissez cochée **Joindre les plaquettes** pour joindre les plaquettes des formations du devis ; décochez celles qui ne servent pas, ou ajoutez-en une autre par son titre.
4. Cochez si vous le souhaitez **Joindre un lien de signature en ligne (bon pour accord)** : le client pourra signer le devis depuis son navigateur.
5. Cliquez sur **Envoyer**.

![Envoyer un devis](capture:devis-envoyer)

Le devis passe à « Envoyé » et son PDF est figé : il ne changera plus, même si les tarifs ou le client changent ensuite. L'opportunité avance d'elle-même à l'étape prévue pour un devis envoyé, et la date de dernier contact du client est mise à jour.

> **Bon à savoir** : l'e-mail part en quelques instants (« E-mail en cours d'envoi… »). S'il échoue, le bandeau « L'e-mail n'est pas parti » en donne la raison : corrigez si besoin puis cliquez sur **Renvoyer**.

> **Bon à savoir** : **Envoyer** est indisponible quand la date de validité est dépassée (modifiez les dates) ou quand le régime de TVA de la société a changé depuis l'enregistrement : ouvrez le brouillon, vérifiez les taux et enregistrez-le.

## Relancer, faire signer, nouvelle version

- **Relancer** envoie un nouveau message avec le même PDF et les mêmes plaquettes ; le devis passe à « Relancé ».
- **Faire signer en ligne** envoie au client un lien personnel, valable 30 jours : il lit le devis, signe et confirme avec un code reçu par e-mail. Le devis passe alors à « Accepté », avec le PDF signé comme exemplaire signé.
- **Nouvelle version** crée un nouveau brouillon (nouveau numéro, mêmes lignes) à modifier puis envoyer ; le devis d'origine, s'il attendait une réponse, passe à « Remplacé » avec la mention **Remplacé par** le nouveau numéro.
