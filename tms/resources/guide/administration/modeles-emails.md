# Les modèles d'e-mails

**À quoi ça sert** : rédiger, au nom de votre organisme, le texte des e-mails envoyés par Octopus-ERP : invitations, devis, relances, convocations, liens de signature, documentation…

1. Dans le menu, ouvrez **Modèles d'e-mails** (rubrique **Admin · Modèles**). Un modèle que vous avez déjà modifié porte la mention **Personnalisé**.
2. Cliquez sur le modèle à modifier.
3. Modifiez l'**Objet** et le **Texte**. Dans la partie **Variables**, cliquez sur une variable (par exemple `{destinataire}`) pour l'insérer à l'endroit du curseur : elle sera remplacée par sa valeur à chaque envoi.
4. Cliquez sur **Aperçu** pour voir le résultat avec des données d'exemple, puis sur **Enregistrer**.
5. Pour vérifier la mise en forme dans une vraie boîte de réception, cliquez sur **Envoyer un e-mail de test** : il part à votre propre adresse.

![La liste des modèles d'e-mails](capture:administration-modeles-emails)

![La modification d'un modèle](capture:administration-modele-email)

> **Bon à savoir** : certaines variables sont obligatoires, comme `{lien}` dans un e-mail qui donne un lien : sans elle, l'enregistrement est refusé. Une variable inconnue ou une accolade mal fermée est refusée aussi.

> **Bon à savoir** : **Rétablir le modèle par défaut** reprend le texte d'origine d'Octopus-ERP. Les e-mails de sécurité (mot de passe oublié, double authentification) portent la mention **Modèle système** et ne se modifient pas.
