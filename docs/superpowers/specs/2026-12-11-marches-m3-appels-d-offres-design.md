# Marchés publics M3 : appels d'offres (cadrage)

Date : 2026-12-11. Statut : **validé par l'utilisateur le 2026-12-11** (relu par un constructeur ; réponses et arbitrages intégrés). Suite de `2026-12-10-region-marches-publics-cadrage.md` (§ M3), après M1 (0.15.67) et M2 (0.15.69).

## 1. Pourquoi

CAP FORMATION gagne une part de son activité Région en répondant à des appels d'offres (AO). Aujourd'hui la réponse se suit hors de l'application : la date limite, les lots visés, les co-traitants et les pièces à déposer sont dispersés, et une fois le marché gagné il faut tout ressaisir dans l'engagement (M1). M3 fait de la réponse à un AO un suivi commercial comme un autre, visible dans le pipeline et les tableaux de bord, qui débouche d'un clic sur l'engagement.

**Succès** : chaque AO en cours est dans le kanban à sa bonne étape ; personne ne découvre une date limite la veille ; on voit avant le dépôt quelles pièces manquent ; un AO gagné devient un engagement M1 avec ses lots gagnés et son groupement, sans ressaisie.

## 2. Décisions de l'utilisateur (2026-12-11)

| Question | Réponse |
|---|---|
| Où suivre les AO ? | **Dans le pipeline CRM** : une opportunité de type « appel d'offres », même kanban, mêmes tableaux de bord. |
| Étapes du kanban ? | **Étapes propres aux AO**, paramétrables : Veille, Go/No-go, En rédaction, Déposé, Gagné, Perdu, Infructueux. Les autres opportunités gardent les leurs. |
| Résultat ? | **Par lot** : lots visés, montant proposé et résultat par lot (gagné, perdu, infructueux). L'engagement ne reprend que les lots gagnés. |
| Groupement ? | **Mandataire + co-traitants** : rôle de CAP, membres (fiches CRM) et leur part ; repris sur l'engagement pour la facturation M4. |
| Pièces de la réponse ? | **Liste à cocher + fichiers** : pièces types par référentiel, une case et un fichier par pièce, ce qui manque se voit avant la date limite. |
| No-go ? | **Perdu avec motif « Non répondu »** (motif ajouté au référentiel des motifs de perte, § 8) ; compte dans les pertes. |
| Rappel de date limite ? | **Responsable + e-mail** : « À traiter » (préavis réglable, 7 jours par défaut) et e-mail au responsable à J-7 et J-2. |
| « Créer l'engagement » ? | **Formulaire pré-rempli** : le formulaire d'engagement M1 s'ouvre rempli depuis l'AO ; l'utilisateur complète type et dates, puis enregistre. Le montant gagné (Σ lots gagnés) devient le montant maximum. |
| Acheteur ? | **Acheteur = compte de l'opportunité**, obligatoirement un financeur de l'annuaire ; transformer en AO une opportunité dont le compte n'est pas un financeur est refusé. |

## 3. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Créer un AO depuis le pipeline (bouton « Nouvel appel d'offres ») ou transformer une opportunité.
- Fiche AO : acheteur = compte de l'opportunité (financeur de l'annuaire, comme M1), référence de consultation, objet, lien vers la plateforme de dépôt, date et heure limites de dépôt (Paris), date de réponse attendue, lots, groupement, pièces.
- Kanban et liste des opportunités filtrables sur « Appels d'offres » ; colonnes = étapes AO.
- Résultat par lot ; l'AO passe en **Gagné** dès qu'au moins un lot est gagné, en **Infructueux** si tous les lots sont infructueux, sinon en **Perdu**. Le passage manuel reste possible (no-go = Perdu + motif).
- « Créer l'engagement » sur un AO gagné : ouvre le formulaire d'engagement M1 pré-rempli (acheteur, référence, intitulé, DAS, responsable, lots gagnés, groupement, montant maximum = Σ lots gagnés) ; type et dates à compléter ; à l'enregistrement, l'engagement est lié à l'AO ; l'AO affiche l'engagement et inversement.
- « À traiter » et e-mails J-7 / J-2 au responsable ; « À traiter » signale aussi les pièces manquantes à moins de 7 jours.

**Non-objectifs (plus tard)**
- Veille automatique BOAMP / profils acheteurs : connecteur isolé dans `Connectors`, incrément à part.
- Dépôt électronique sur la plateforme de l'acheteur, signature électronique des pièces.
- Rédaction assistée du mémoire technique.
- Facturation en co-traitance : M4 (la part de chaque membre est seulement notée ici).

**Anti-objectifs**
- Un AO qui sort des tableaux de bord commerciaux ou fausse le CA prévisionnel (montant = somme des lots visés encore en jeu).
- Ressaisir dans M1 ce qui est déjà sur l'AO.
- Coder les étapes, rôles ou pièces en dur : ce sont des référentiels de l'organisme (règle 7).

## 4. Approches considérées

1. **A — type d'opportunité, champs AO dans Marchés (retenue)**. Crm gagne un **type** d'opportunité déclaré par registre (`OpportunityKinds::register` dans `boot()`) avec sa liste d'étapes ; Marchés déclare le type « appel d'offres », porte ses tables (AO, lots, groupement, pièces) et un bloc sur la page de l'opportunité (registre `OpportunityBlocks`, sur le modèle de `SessionBlocks`). Crm n'importe pas Marchés : il expose le registre et un évènement de changement d'étape. Garde un seul pipeline commercial, respecte les frontières.
2. **B — tout dans Crm** : colonnes AO sur `opportunities`. Plus court, mais Crm apprendrait les lots et les engagements de Marchés (frontière violée, Crm importerait Marchés).
3. **C — liste à part dans Marchés** : écartée par l'utilisateur (hors pipeline et tableaux de bord).

## 5. Ce qui change, par module

**Crm**
- `opportunities.kind` (texte court, `standard` par défaut) : comportement déclaré par registre, pas une liste métier ; le libellé et les étapes viennent du type déclaré.
- Une liste d'étapes par type : nouveau référentiel « Étapes des appels d'offres » (`tender_stage`), avec le même `meta.outcome` (`won` / `lost`) que `pipeline_stage` et une probabilité par étape ; « Infructueux » = `meta.outcome = lost` avec un motif implicite. L'étape d'une opportunité est validée contre la liste de son type.
- Kanban, liste, fiche et filtres : filtre « Type » ; le kanban filtré sur un type montre ses colonnes ; sans filtre, les AO apparaissent dans les colonnes Gagné / Perdu communes seulement par leur issue (à préciser au plan : vue mixte).
- Registre `OpportunityBlocks` (bloc sur la page d'une opportunité) et évènement public `OpportunityStageChanged`.
- Tableaux de bord : un AO compte comme toute opportunité (pondéré, gagné, perdu) ; filtre par type.

**Marchés**
- Tables (avec `tenant_id`, RLS, `BelongsToTenant`, audit) :
  - `tenders` : `opportunity_id` (unique), référence de consultation, objet, URL de la plateforme, `deadline_at` (horodatage Paris), `answer_expected_on`, rôle de CAP (référentiel « Rôles en groupement » : Seul, Mandataire, Co-traitant, Sous-traitant), `commitment_id` (nul tant que non créé).
  - `tender_lots` : numéro, intitulé, montant proposé HT, résultat (référentiel « Résultats de lot » : En attente, Gagné, Perdu, Infructueux, avec `meta.outcome`).
  - `tender_members` : membre du groupement (fiche organisation CRM), rôle, part (%) ; CAP n'y figure pas (son rôle est sur `tenders`).
  - `tender_documents` : type de pièce (référentiel « Pièces de réponse » : DC1, DC2, Mémoire technique, BPU/DPGF, Attestations…), fourni (case), fichier (`TenantStorage`), commentaire.
- Montant de l'opportunité = somme des lots encore en jeu (non perdus / infructueux), recalculé à chaque changement de lot.
- Écoute de `OpportunityStageChanged` ; le résultat des lots pilote l'étape (règle § 3).
- « Créer l'engagement » : formulaire M1 existant pré-rempli (paramètre `tender`), enregistré par `CommitmentWriter` ; lots gagnés → lots M1 (n°, intitulé) ; groupement copié sur l'engagement (§ 8).
- « À traiter » (groupe Marchés) et e-mails J-7 / J-2 : planifié par `ForEachTenant::run()`, envoi par notification en file (`TenantAwareJob`), une seule fois par AO et par échéance (table de suivi des envois) ; préavis « À traiter » dans les réglages des marchés publics (7 jours par défaut).
- Droits : réutiliser ceux des opportunités pour voir/modifier un AO (`crm.opportunities.*`, même périmètre) ; « Créer l'engagement » exige en plus `marches.manage`.

## 6. Contraintes

- Règles du dépôt : RLS, frontières (`ModuleBoundariesArchTest`), référentiels par organisme stockés par id, montants en centimes (`brick/math`), jours et heures de Paris, français partout, TDD.
- Une date limite est une heure précise (ex. 12 h 00) : stockée en horodatage, affichée en heure de Paris.
- Fichiers des pièces : `TenantStorage`, taille et types comme les pièces jointes existantes ; données personnelles absentes du journal.
- Suppression d'un AO lié à un engagement : refusée tant que l'engagement existe (ou lien coupé, à trancher au plan).

## 7. Laissé au constructeur

- Détails du kanban mixte (tous types) et de la migration des opportunités existantes (`kind = standard`).
- Forme exacte de l'écran AO (bloc sur la fiche opportunité, onglets ou sections).
- Texte des e-mails et des libellés d'« À traiter ».
- Découpage du plan en tâches.

## 8. Arbitrages de la relecture (mes choix, à corriger si besoin)

1. **Étape pilotée par les lots** : tant qu'un lot est « En attente », l'étape ne bouge pas automatiquement. Quand tous les lots sont décidés : au moins un gagné → Gagné ; tous infructueux → Infructueux ; sinon → Perdu. Un passage manuel à Gagné est refusé sans lot gagné (« Indiquez d'abord le lot gagné. ») ; un passage manuel à Perdu (no-go) laisse les lots en attente tels quels et ne change pas leur résultat ; un lot modifié sur un AO clos recalcule l'étape selon la même règle. Pas de boucle : l'écoute de `OpportunityStageChanged` ne modifie jamais les lots.
2. **Motifs de perte** : trois motifs livrés avec une clé `meta.tender` : « Non répondu » (`no_go`, choisi à la main pour un no-go), « Lots non retenus » (`lots_lost`, pris d'office quand les lots ferment l'AO en Perdu) et « Infructueux » (`unsuccessful`, pris d'office pour Infructueux). Un passage automatique n'a donc jamais à demander de motif ; un passage manuel le demande comme aujourd'hui. Recherche par `meta`, jamais par libellé.
3. **Groupement sur l'engagement** : copie à la création (table `commitment_members` : organisation, rôle, part ; plus `commitments.own_role_id` pour le rôle de CAP), modifiable ensuite sur l'engagement ; un engagement créé sans AO peut aussi la remplir. M4 lit cette table.
4. **Fonctions Crm liées à `pipeline_stage`** : la liste « Étapes des appels d'offres » a son propre seuil de lead (réglage à côté de l'actuel, 2ᵉ étape « Go/No-go » par défaut) pour que les AO comptent dans l'indicateur « leads » ; un AO n'a pas de devis (bouton masqué, envoi refusé) : la réponse est la pièce « BPU/DPGF ».
5. **Transformer une opportunité en AO** : seulement une opportunité ouverte, sans devis, dont le compte est un financeur ; elle arrive à l'étape « Veille » (un changement d'étape est historisé) ; pas de retour arrière vers une opportunité standard.

## 9. Décisions validées (2026-12-12, décidé en délégation par la session principale, sur instruction de l'utilisateur)

Validées telles quelles par la session de pilotage, l'utilisateur ayant délégué les décisions : un appel d'offres compte comme piste dès sa 2e étape ; les motifs de perte valent aussi pour les opportunités classiques ; le texte de l'e-mail de date limite est fixe.
