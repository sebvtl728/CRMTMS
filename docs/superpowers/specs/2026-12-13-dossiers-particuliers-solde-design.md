# Inscrire des particuliers en lot et dossier « Soldé »

Date : 2026-12-13. Deux frictions vues en créant les données de démo (marché Région / France Travail, lot 9 « Restauration »). Autorité : `2026-11-11-tms-design.md`, `2026-11-15-lot2a-dossiers-sessions-design.md`, `2026-11-17-0.9-factures-design.md`, `2026-11-19-0.9.1-reglements-relances-design.md`.

## 1. Demandeurs d'emploi : un dossier par personne

### Constat

Pour une action France Travail ou Région de 12 places, chaque stagiaire doit aujourd'hui être une fiche « Particulier » (`people.is_individual`), avoir son dossier (`DossierWriter`, `account_person_id`), son financement, puis être inscrit à la session : 4 écrans × 12.

### Deux pistes

| | A. Un dossier par particulier | B. Un dossier unique, client = financeur |
|---|---|---|
| Facturation | Une facture par dossier au financeur (`pays_directly`) ; reste au particulier = 0. En marché facturé par engagement, Marchés regroupe déjà tout (`InvoicedElsewhere`) : pas une facture par personne. | Une facture au financeur pour tout le groupe, au prix × nombre de stagiaires. |
| BPF | Catégorie de stagiaire par inscription (identique) ; produit rattaché au **financement** (type « Pouvoirs publics / France Travail ») : ligne BPF juste. | Produit rattaché au **contractant** : le financeur public apparaît comme « entreprise » cliente ; pas de financement, donc type de financeur absent. |
| Marchés | Une place = une inscription couverte par un financement rattaché au lot (`PlaceCounts`) : chaque financement se rattache au lot. | Aucun financement : **zéro place comptée**, consommation et bilans vides. Il faudrait un financement du financeur sur son propre dossier (incohérent). |
| Documents | Contrat (particulier), convocation, attestation par personne, comme aujourd'hui. | Une convention au financeur ; attestations par inscription. |
| Abandon, sortie, RGPD | Par dossier, déjà géré (dédit au contractant particulier, anonymisation des dossiers de particulier). | Dédit au financeur, à recalculer à la main. |

**Choix : A.** Elle garde le modèle (un financement par personne, ce que Marchés, la facturation et le BPF lisent déjà) ; seule la saisie est lourde, on la rend groupée. B casserait le comptage des places des marchés.

### Parcours retenu

Page d'une session, onglet Stagiaires : bouton **« Inscrire des particuliers »** (droits `sessions.sessions.update` sur la session et `sessions.dossiers.update`), à côté de « Inscrire des stagiaires ». Une fenêtre :

- société émettrice (défaut : celle par défaut), prix par stagiaire HT (défaut : tarif particulier de la formation, sinon tarif entreprise) ;
- financeur facultatif (fiche financeur du CRM), type de financeur, état du financement (défaut « Demandé ») : un financement par dossier du montant du prix, sur tout le dossier, « paie directement » selon la fiche du financeur (défaut oui) ;
- liste de personnes : recherche dans le CRM ou saisie nom / prénom / e-mail / date de naissance (« Créer quand même » sur doublon) ; date d'entrée commune.

En **une transaction** (`Sessions\Dossiers\IndividualDossiers`), pour chaque personne : fiche créée « Particulier » (`Crm\Public\Trainees::create`, `is_individual`) ou passée « Particulier » si elle existe (`Trainees::markIndividual`, nouveau, journalisé) ; dossier (`DossierWriter::create`, contractant = la personne, DAS de la formation, une ligne « formation » au prix, par stagiaire) ; inscription (`Enrolments::enrol`, places et liste d'attente) ; financement (`FundingWriter::create`). Une personne refusée : rien n'est écrit, erreurs `trainees.<j>[.<champ>]` comme `GroupEnrolment`. Au plus 50 personnes. Une personne déjà inscrite à la session est refusée par `Enrolments` (doublon).

Hors périmètre : rattachement au lot d'un marché (fait par Marchés, « Rattacher » / financer un lot, session parallèle) ; documents envoyés en masse.

## 2. Statut « Soldé » du dossier

### Cause

`DossierStatus::Settled` existe depuis le lot 2a (« lot 3 : Facturé → Soldé ») mais **aucun code ne le pose** : la 0.9.1 a calculé l'état de paiement des factures (`Balances`) sans relier les règlements à l'état du dossier. C'est un bug (transition jamais déclenchée), pas un choix.

### Règle

- « Facturé » (inchangé) : dossier réalisé, plus rien à facturer ni en attente (`Due` : `rows` et `soon` vides).
- **« Soldé »** : dossier « Facturé » dont toutes les factures émises ont un reste dû ≤ 0 (`Balances`, TTC − avoirs − affectations).
- Retour : un règlement modifié ou supprimé → « Facturé » ; un avoir qui laisse quelque chose à facturer → « Réalisé » (depuis « Facturé » ou « Soldé »).
- Mensuel : un mois facturé et payé alors que d'autres restent à clôturer ou facturer → le dossier reste « Réalisé » (ou « En cours ») : c'est voulu, le bloc Facturation montre déjà « Reste à encaisser » et « À facturer / Rien pour le moment : … ».

### Mise en œuvre

`Finance\Payments\DossierSettlement::follow()` appelé dans la transaction de `Payments::record|update|delete` (après le verrou des factures) et par `InvoiceValidator::followDossier` ; transitions `DossierTransitions::markSettled|unmarkSettled` exposées par `Sessions\Public\DossierStates`. Les dossiers déjà payés avant cette version passent « Soldé » au prochain règlement ou avoir qui les touche (pas de reprise automatique).
