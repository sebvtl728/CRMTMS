# Bouton « Financeur public » dans « Ajouter un financement »

Demande : « dans la fiche Ajouter un financement il faut rajouter un bouton Financeur Publique avec la liste qui affiche la liste des financeurs pour valider le financement ».

## Intention

Choisir un financeur public (Région, France Travail, CPAM, CARSAT…) sans le chercher par son nom : un bouton à côté de « Entreprise » et « Personne » affiche la liste des financeurs publics de l'organisme.

## Décisions

- La liste = fiches entreprises du CRM portant un type d'organisation `meta.funder` de nature publique (`Crm\Public\Funders`, déjà utilisé par Finance › Financeurs). Aucune liste en dur : le type se règle dans Administration › Listes, la fiche dans le CRM.
- « Valider » = choisir le financeur seulement (réponse de l'utilisateur : option 1). L'état du financement reste un champ à part ; le n° de prise en charge reste facultatif.
- Le financement enregistré reste un financement d'entreprise (`funder_organisation_id`) : rien ne change côté serveur hors options du formulaire.
- Liste déroulante triée par nom ; les règles de facturation du financeur (« Paie directement l'organisme ») s'appliquent comme pour une entreprise.
- Liste vide : message qui dit comment créer un financeur public.
- Un financement existant dont le financeur est dans la liste s'ouvre sur le bouton « Financeur public ».

## Approches écartées

- Nouveau référentiel « Financeurs publics » : doublon des fiches entreprises et des types d'organisation existants.
- Passer l'état à « Accordé » au choix du financeur : refusé par l'utilisateur.
