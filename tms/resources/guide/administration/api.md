# L'API

**À quoi ça sert** : laisser vos autres outils parler à Octopus-ERP sans ressaisie. Votre site web peut afficher le catalogue et les places libres et envoyer ses candidatures, un commanditaire peut envoyer ses listes de stagiaires, un tableau de bord peut lire vos chiffres.

1. Dans le menu, ouvrez **API** (rubrique **Admin · Technique et sécurité**).
2. Dans **Fonctions**, allumez seulement ce dont vous avez besoin. Toutes les fonctions sont éteintes au départ.
3. Dans **Clés d'accès**, cliquez sur **Nouvelle clé**, donnez-lui le nom de l'outil (par exemple « Site web »), cochez ses fonctions et, pour un commanditaire, choisissez son organisation : elle deviendra le prescripteur des candidatures reçues.
4. Copiez la clé affichée et transmettez-la à la personne qui branche l'outil : **elle ne sera plus jamais affichée**.
5. Le **Journal des appels** montre chaque appel : clé, fonction, date et résultat.

> **Bon à savoir** : une clé n'ouvre que les fonctions cochées pour elle **et** allumées pour l'organisme. Éteindre une fonction la ferme tout de suite pour toutes les clés.

> **Bon à savoir** : une clé perdue ou divulguée se **révoque** en un clic : l'outil qui l'utilisait perd l'accès immédiatement. Créez-en alors une nouvelle.

> **Bon à savoir** : les candidatures et les stagiaires reçus n'entrent pas directement dans le CRM : ils attendent dans **Candidats › Reçues par l'API**, où un gestionnaire les vérifie.

La documentation technique, à transmettre au prestataire de votre site, s'obtient auprès de l'équipe qui installe Octopus-ERP (« Documentation de l'API »).
