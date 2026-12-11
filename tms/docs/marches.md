# Marchés publics (M1, M2)

Guide de l'utilisateur. Réglages et droits : `admin.md` (§ 28) ; tables : `data-dictionary.md` (« Module Marchés publics »).

Le module décrit ce qu'un acheteur public (la Région, France Travail…) achète à l'organisme : un **engagement** (marché, accord-cadre, convention ou aide individuelle) découpé en **lots**. On y rattache les **sessions** et les **financements** des stagiaires pour suivre les places consommées. La facturation et le reporting des marchés viendront dans les incréments suivants.

## 1. Créer un engagement

Menu **Marchés publics** › **Nouvel engagement** (droit « Gérer les marchés publics »).

- **Type**, **Acheteur** (un financeur de l'annuaire), **Intitulé**, **N°** du marché ou de la convention (unique pour un même acheteur), **DAS**, **Début** et **Fin**, **Montant maximum HT**, **Mode de facturation**, **Responsable**, **Notes**.
- À l'enregistrement, un premier lot « Lot unique » est créé. Un engagement garde toujours au moins un lot.
- L'acheteur ne se change plus une fois des financements rattachés.
- L'**état** se calcule chaque jour : *À venir*, *En cours*, *Terminé*.

## 2. Les lots

Sur la fiche de l'engagement, **Ajouter un lot** ou le crayon d'un lot : numéro, intitulé, **places achetées** (vide = sans plafond), **prix unitaire HT** et son **unité**, **heures achetées**, **formations couvertes** (aucune cochée = toute formation).

- Une formation ne se retire pas d'un lot tant qu'une session de cette formation y est rattachée.
- Un lot qui a des sessions ou des financements rattachés ne se supprime pas.
- Une formation couverte par un lot ne se supprime pas du catalogue.

## 3. Rattacher une session

Depuis la fiche de l'engagement (**Rattacher une session** sous le lot, recherche par intitulé, numéro ou formation) ou depuis la page de la session (bloc **Marché public**).

- La formation de la session doit être couverte par le lot ; une session ne relève que d'un lot.
- Ce rattachement **ne compte aucune place** : il range la session sous le marché et fait **proposer** le lot sur le dossier de ses stagiaires.

## 4. Rattacher un dossier (ses financements)

Sur la page du dossier, la carte **Informations** montre le champ **Marché / lot** dès que le dossier a un financement dont le financeur est l'acheteur d'un engagement.

- Le lot est **proposé** quand toutes les sessions des stagiaires financés sont rattachées au même lot de cet acheteur (rien n'est enregistré tant que vous ne cliquez pas sur **Rattacher**).
- **Rattacher** relie au lot tous les financements de l'acheteur sur ce dossier (sauf un financement refusé). « Aucun lot » puis **Détacher** les retire.
- Sans financement de l'acheteur sur le dossier, ajoutez-le d'abord dans la section Financements.

## 5. Lire les places

Règle : **une place = un stagiaire financé par le lot**, compté une fois par lot.

- **Entrées** : inscrits, confirmés et abandons (un abandon consomme la place) ;
- **En attente** : liste d'attente, à part ;
- **Restantes** : achetées moins entrées ; *Dépassement de N places* quand le lot est dépassé.
- Un financement refusé, une inscription annulée ne comptent pas.
- Dans une session mixte (stagiaires de la Région et d'un OPCO), seuls les stagiaires de la Région occupent une place. Une session rattachée signale les stagiaires **sans financement du marché**.

Les places apparaissent dans la liste des engagements, sur la fiche de l'engagement (par lot et au total), sur la page de la session et sur la fiche du financeur (bloc **Marchés publics**).

## 6. Bons de commande (M2)

Sur un marché à bons de commande, l'acheteur lance chaque action par un **bon de commande** : une session, avec des places, des heures et un montant commandés.

- Sur la fiche de l'engagement, dans le lot : **Ajouter un bon de commande**. Indiquez son **N°** (unique dans le marché), sa **Date**, la **Session** visée (à préciser plus tard si elle n'est pas encore créée), les **places**, **heures** et le **montant HT** commandés, et si besoin sa période.
- Choisir la session la range sous le lot. Une session rangée sous un autre lot, ou qui a déjà un bon de commande, est refusée.
- Une période qui dépasse celle du marché est acceptée avec un avertissement.
- Une session visée par un bon de commande ne se détache pas du lot ; un lot ou un engagement qui a des bons de commande ne se supprime pas.

## 7. Lire la consommation

Pour chaque bon de commande, le tableau montre le **consommé / commandé** : places, heures réalisées (émargement et heures saisies) et montant. Seuls comptent les stagiaires **financés par le lot** (même règle que les places) ; leurs heures ne comptent que s'ils sont inscrits, confirmés ou ont abandonné.

- **Montant consommé** : selon l'unité du lot, heures réalisées × prix unitaire (« Heure stagiaire ») ou places × prix (« Place ») ; un lot au forfait ou sans unité n'a pas de montant calculé.
- Sous le tableau, deux totaux : **consommé sous bons de commande / commandé**, puis **consommé sur tout le lot / places et heures du lot**. Une session avec des stagiaires financés mais **sans bon de commande** est signalée.

## 8. Alertes

En tête de la fiche, un encadré **Alertes** liste :

- les **dépassements** : places ou heures du lot, places, heures ou montant d'un bon de commande, montant maximum du marché ; ils restent signalés jusqu'à 90 jours après la fin du marché ;
- les **fins proches** : fin du marché ou d'un bon de commande dans le préavis réglé par l'administrateur (30 jours par défaut).

La liste des engagements montre le nombre d'alertes et se filtre sur **Avec alerte** et **Mes engagements**. Le **responsable** de l'engagement voit ses marchés en alerte dans **À traiter** (groupe **Marchés**).
