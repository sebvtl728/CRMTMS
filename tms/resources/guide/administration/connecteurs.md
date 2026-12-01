# Les connecteurs

**À quoi ça sert** : relier Octopus-ERP à vos autres logiciels : votre messagerie pour envoyer les e-mails au nom de l'organisme, l'agenda Outlook, l'annuaire des entreprises, l'intelligence artificielle.

1. Dans le menu, ouvrez **Connecteurs** (rubrique **Admin · Technique et sécurité**). La liste indique l'**État** de chaque connecteur : **Non configuré**, **Actif** ou **Désactivé**.
2. Cliquez sur **Configurer** sur la ligne du connecteur, par exemple **Serveur SMTP (envoi d'e-mails)**.
3. Choisissez la **Portée** : **Tout l'organisme (par défaut)** ou une seule société.
4. Renseignez les réglages et les identifiants fournis par votre prestataire informatique, cochez **Connecteur activé**, puis cliquez sur **Enregistrer**.
5. Cliquez sur **Tester la connexion** : le résultat s'affiche en quelques secondes.

![Les connecteurs](capture:administration-connecteurs)

![La configuration du serveur SMTP](capture:administration-connecteur-smtp)

> **Bon à savoir** : les mots de passe et clés sont enregistrés chiffrés et ne sont jamais réaffichés. Laisser un champ secret vide garde la valeur actuelle ; pour l'effacer, cliquez sur **Effacer** à côté du champ.

> **Bon à savoir** : la partie **Dernières exécutions** liste les derniers envois et tests, avec leur résultat. Une exécution en échec peut être relancée avec **Relancer**. Pour connecter l'agenda Outlook ou une boîte Microsoft 365, votre prestataire informatique doit d'abord déclarer une application chez Microsoft : transmettez-lui la demande.
