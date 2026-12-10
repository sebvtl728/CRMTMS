# Région et marchés publics : note de cadrage

Date : 2026-12-10. Statut : approche et découpage validés par l'utilisateur ; chaque incrément aura sa propre spec détaillée avant d'être codé.

## 1. Intention

CAP FORMATION travaille aussi avec la **Région** (et plus largement les acheteurs publics) : marchés gagnés sur appel d'offres, conventions ou subventions, aides individuelles. Aujourd'hui Octopus ne sait gérer qu'un financeur de dossier (OPCO, Région, entreprise…) : rien ne décrit le **marché** lui-même ni sa consommation. But : suivre cette activité de bout en bout (réponse à l'appel d'offres → exécution du marché → stagiaires orientés → facturation → reporting) sans ressaisie hors de l'application.

## 2. Questions posées et réponses (2026-12-10)

| Question | Réponse |
|---|---|
| Comment CAP FORMATION travaille-t-il avec la Région ? | Les trois : **marchés publics gagnés**, **subventions / conventions**, **aides individuelles**. |
| Que gérer en priorité ? | Les quatre : **réponse aux appels d'offres**, **suivi du marché gagné**, **stagiaires orientés**, **reporting et facturation**. |
| Facturation et reporting aujourd'hui ? | **Ça dépend du marché**. |
| Modes de facturation existants ? | Les quatre : **par stagiaire / dossier**, **globale par action ou lot** (heures réalisées × prix unitaire), **avance, acomptes, solde**, **forfait par place**. |
| Échéance ? | **Une partie avant le test réel** de début décembre : **rattacher sessions et stagiaires à un marché**. Le reste ensuite. |
| Approche ? | **A — module Marchés** (ci-dessous). |
| Ordre des incréments ? | **M1 → M2 → M3 → M4 → M5 → M6**. |

## 3. Ce qui existe déjà (à réutiliser, pas à refaire)

- **Annuaire des financeurs** (Finance, spec `2026-11-30-finance-financeurs-design.md`) : les Régions sont des fiches entreprise de type « financeur public » (`Crm\Public\Funders`) ; `funder_profiles` porte Chorus Pro (SIRET, code service), délai de paiement, pièces à joindre. Une facture de dossier vers un financeur Chorus reprend le code service et le n° de prise en charge.
- **Financements de dossier** (Sessions, `fundings`) : type par référentiel `funding_type`, financeur, montant accordé, n° de prise en charge, « paie directement ».
- **Facture libre et co-traitance** (Finance) : facture sans dossier, lignes co-traitées et reversements — utile pour un groupement d'opérateurs.
- **Opportunités** (Crm) : pipeline, étapes et origines paramétrables, actions, échéances, pièces jointes.
- **Infos collectives et candidatures** (Admissions) : entrée des publics orientés.
- **Registres** : `Sessions\Public\SessionBlocks`, `DossierBlocks`, `Billing`, `RealisedHours`, `Crm\Public\FicheBlocks`, `Catalogue\TrainingBlocks`.
- **Export Région/FSE** : modèle CSV d'import de la plateforme Région (58 colonnes) reçu le 2026-12-08 ; en pause, attente des listes de valeurs admises.

## 4. Approches considérées

- **A — nouveau module `Marches` (retenue)**. Le module possède les engagements publics (marché, accord-cadre, convention, aide), leurs lots, bons de commande et rattachements ; il lit Sessions, Crm et Catalogue par leurs services publics et s'affiche dans leurs pages par leurs registres de blocs. Sessions, Crm, Catalogue, Finance n'importent pas Marches. Les appels d'offres sont un **type d'opportunité du CRM** (pipeline déjà là) ; « gagné » crée l'engagement. Chaque incrément se livre seul.
- **B — tout dans Finance** (écartée) : plus rapide au début, mais Finance porterait places, sessions et prescriptions, hors de son rôle ; le module grossit mal.
- **C — un type de financement « Région » + n° de marché en texte** (écartée) : presque gratuit, mais ni places, ni consommation, ni facturation globale ; ne répond pas à la demande.

## 5. Buts, non-buts, anti-buts

**Buts** : un engagement public décrit une fois (acheteur, n°, période, lots, places, prix) ; sessions et dossiers y sont rattachés ; on voit à tout moment places et heures achetées / consommées / restantes ; on facture selon le mode du marché ; on produit l'export et les bilans demandés par la Région.

**Non-buts (pour l'instant)** : dépôt automatique d'une réponse sur un profil acheteur ; dépôt automatique sur Chorus Pro (connecteur futur, déjà hors périmètre de la spec financeurs) ; rédaction du mémoire technique.

**Anti-buts** : coder en dur une Région, un mode de financement ou une unité de prix (tout est référentiel par organisme) ; dupliquer les financeurs dans une autre table ; faire lire à Marches les tables de Sessions ou de Finance ; double saisie d'un stagiaire entre Octopus et la plateforme Région.

## 6. Incréments

### M1 — Socle Marchés (avant le test réel)

- **Engagement public** (`public_commitments`, module `Marches`, tenant + RLS + `BelongsToTenant`) : type (référentiel `commitment_type` : marché, accord-cadre, convention / subvention, aide individuelle), acheteur = fiche financeur (`Crm\Public\Funders`), intitulé, n° de marché / convention, DAS, dates de début et de fin, montant maximum (centimes), mode de facturation (référentiel `commitment_billing_mode`, stocké pour M4), notes, pièces jointes, suppression logique.
- **Lots** (`commitment_lots`) : n° et intitulé, formations du catalogue couvertes, places achetées, prix unitaire (centimes) et unité (référentiel `pricing_unit` : heure stagiaire, place, forfait), volume d'heures éventuel.
- **Rattachements** : une session à un lot (table de Marches, bloc « Marché » sur la session par `SessionBlocks`) ; un financement de dossier au lot (bloc par `DossierBlocks`, proposé quand le financeur du financement est l'acheteur de l'engagement).
- **Compteur** : places achetées / occupées (inscriptions non annulées des sessions rattachées, lues par un service public de Sessions en requête groupée) / restantes, par lot et pour l'engagement.
- **Écrans** : liste des engagements (filtres acheteur, type, période, DAS), fiche engagement (lots, sessions, compteur), bloc sur la fiche financeur (`FicheBlocks`).
- **Droits** : `marches.commitments.view|manage` avec périmètre (`own`, `das`, `all`).
- **Hors M1** : bons de commande, heures consommées, alertes, facturation.

### M2 — Bons de commande et consommation

Bons de commande d'un lot (n°, date, places ou heures commandées, montant) ; consommation en heures réalisées (`Sessions\Public\RealisedHours`) et en places ; alertes de dépassement (places, heures, montant maximum) et de fin de période sur l'accueil des responsables.

### M3 — Appels d'offres

Type d'opportunité « appel d'offres » dans le CRM (étapes paramétrables : veille, go/no-go, en rédaction, déposé, gagné / perdu / infructueux) ; champs : acheteur, référence de consultation, date limite de dépôt (rappel), lots visés, groupement / co-traitants, pièces de la réponse. « Gagné » crée l'engagement M1 pré-rempli. La veille automatique (BOAMP, API open data) viendra plus tard comme connecteur isolé (`Connectors`).

### M4 — Facturation au marché

Selon le mode de l'engagement : **par dossier** (existant, n° de marché reporté sur la facture) ; **global par lot** (heures réalisées × prix unitaire sur une période) ; **forfait par place** ; **avance, acomptes, solde** (échéancier de l'engagement, solde sur bilan). Factures émises par Finance (nouvelle origine de facture), Chorus Pro repris du profil financeur. Marches fournit les quantités par un service public ; Finance calcule et facture.

### M5 — Stagiaires orientés

Prescripteur (France Travail, Mission locale, Cap emploi… : fiche du CRM), n° de prescription, date, places réservées par prescripteur ; sur la candidature et le dossier ; attestations d'entrée et de sortie (PDF via `PdfRenderer`), suivi des sorties (emploi, formation, autre : référentiel).

### M6 — Reporting Région / FSE

Export CSV au format d'import de la plateforme Région (spec dédiée dès réception des listes de valeurs ; champs manquants recueillis dans la fiche candidat, NIR chiffré et masqué, listes = référentiels) ; bilans d'engagement (entrées, sorties, heures, résultats) exportables.

## 7. Laissé au constructeur

Noms exacts des tables et routes, forme des écrans (design system `DESIGN.md`), découpage des services publics de lecture ajoutés à Sessions, règles de verrouillage. Chaque incrément suit les règles du dépôt : TDD, `tms-new-table`, `tms-query-budget`, dictionnaire de données, guide utilisateur, CHANGELOG.

## 8. Points ouverts (à trancher dans la spec de chaque incrément)

- M1 : une session peut-elle relever de **plusieurs lots** (ou plusieurs engagements) ? Proposition : un seul lot par session.
- M1 : « place occupée » = inscription confirmée, ou aussi liste d'attente ? Proposition : confirmée seulement.
- M4 : prorata d'une place en cas d'abandon (forfait par place) — dépend du marché ; à recueillir sur un vrai marché CAP FORMATION.
- M6 : listes de valeurs de la plateforme Région (en attente de l'utilisateur).
