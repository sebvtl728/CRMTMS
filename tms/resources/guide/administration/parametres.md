# Sécurité, automatismes et sauvegardes

**À quoi ça sert** : régler les règles de connexion de tous les comptes, choisir ce qu'Octopus-ERP envoie tout seul chaque matin, et surveiller les sauvegardes.

## Sécurité

1. Dans le menu, ouvrez **Sécurité** (rubrique **Admin · Technique et sécurité**).
2. Cochez **Imposer la double authentification à tous les comptes** si vous voulez l'exiger de chacun : chaque compte devra la configurer à sa prochaine action.
3. Réglez **Déconnexion après inactivité (minutes)**, entre 15 et 480 minutes (120 par défaut).
4. Cliquez sur **Enregistrer**.

![L'écran Sécurité](capture:administration-securite)

## Automatismes

1. Ouvrez **Automatismes** (rubrique **Admin · Listes et réglages**).
2. Pour chaque envoi automatique, cochez ou réglez ce que vous souhaitez : **Convocations** (nombre de jours avant le début de la session), **Rappel la veille**, **Émargement en ligne**, **Convention de formation**, **Attestations et certificats de réalisation**, **Livret d'apprentissage**, **Livret de stage** et **Relance des signatures en attente**.
3. Cliquez sur **Enregistrer**. Les envois partent chaque matin à 7 h 15 ; **Exécuter maintenant** les lance tout de suite.

![L'écran Automatismes](capture:administration-automatismes)

> **Bon à savoir** : un automatisme n'envoie jamais deux fois la même chose : une convocation déjà envoyée, même à la main, n'est pas refaite. Les textes des e-mails envoyés se règlent dans **Modèles d'e-mails**.

## Sauvegardes

L'écran **Sauvegardes** (vérifier les sauvegardes, brancher un NAS, préparer un export, récupérer des données) a sa propre page : voir **Les sauvegardes**.

D'autres écrans de réglage sont décrits avec le domaine qu'ils concernent (réglages du CRM, de la facturation, des documents…).
