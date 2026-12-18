# Valider les candidatures reçues par l'API

**À quoi ça sert** : le site web de l'organisme ou un commanditaire (par exemple la CARSAT) peut envoyer des candidatures et des listes de stagiaires directement dans Octopus. Rien n'est créé tant que vous n'avez pas vérifié : chaque personne reçue attend dans la liste **Reçues par l'API**.

## Vérifier une réception

1. Dans le menu, rubrique **Formation**, ouvrez **Reçues par l'API**. Vous voyez les réceptions des formations de vos DAS : date, outil qui l'a envoyée, formation, session visée et nom.
2. Cliquez sur **Vérifier**. Octopus cherche les personnes déjà connues qui lui ressemblent (même nom, e-mail ou téléphone).
3. Choisissez **Nouvelle personne**, ou la personne existante à compléter. Pour une personne existante, les champs vides sont remplis ; une valeur différente n'est remplacée que si vous cochez la case.
4. Cliquez sur **Valider**. La candidature est créée à l'étape **Identifié**, avec la formation, la session visée, l'origine réglée par l'administrateur et, pour une liste d'un commanditaire, le prescripteur et la référence de la liste.

Si la session visée a été annulée entre-temps, la candidature est créée sans session. Si la formation a été retirée du catalogue, la personne est créée sans candidature : un message vous le signale.

## Écarter une réception

Un doublon, un envoi de test ou un message hors sujet ? Cliquez sur **Écarter** et indiquez le motif si besoin. Les données reçues sont effacées.

## Tout valider d'un coup

**Valider sans vérification** valide, comme nouvelles personnes, toutes les réceptions qui ne ressemblent à personne. Celles qui ressemblent à une personne connue restent à vérifier une par une.

Une réception qui n'est pas traitée en 6 mois est écartée automatiquement et ses données sont effacées.
