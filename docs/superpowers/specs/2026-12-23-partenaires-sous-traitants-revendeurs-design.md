# Partenaires : sous-traitants et revendeurs — conception

Date : 2026-12-23. Statut : à valider (questions de l'utilisateur closes).

## 1. Intention

Demande de l'utilisateur : « dans la partie CRM il faut une partie revendeur/sous traitant. cette partie permet
d'acheter une formation. il faut donc dans ce nouveau module pouvoir indiquer le nom et prix de la formation
(ex : 1800 € pour une formation par jour) ; sur cette formation il faut pouvoir déterminer ou un prix ou un % et à
partir de ceci il faut pouvoir déterminer le CA pour CAP FORMATION sur chaque formation. Il faut retrouver ces
mouvements dans le tableau de bord, et le tableau de bord mois/direction. »

Complément de l'utilisateur : enregistrer **sur la même ligne** le prix de vente et le coût d'achat ; champs client,
prestation, date, sous-traitant, prix de vente HT, coût HT du sous-traitant, frais annexes HT ; calculs
automatiques de marge, taux de marque et taux de marge ; une fiche par sous-traitant avec ses tarifs ; lien au
devis ; **marge prévisionnelle** (au devis) et **marge réelle** (après la facture du sous-traitant) ; rapport
filtrable par période, client, prestation et sous-traitant.

Les deux sens existent (réponse de l'utilisateur) :

- **Sous-traitance** : CAP FORMATION vend une formation à son client et la fait réaliser par un sous-traitant,
  qu'elle paie (montant ou % du prix).
- **Revente** : un revendeur vend une formation de CAP FORMATION ; CAP FORMATION lui laisse une commission
  (montant ou % du prix). Deux façons de facturer existent (réponse de l'utilisateur : « j'ai besoin des 2 ») :
  le **revendeur facture** son client et reverse à CAP FORMATION le prix moins sa commission, ou **CAP FORMATION
  facture** le client et verse ensuite la commission au revendeur.

Dans les deux cas, **CA de CAP FORMATION (marge) = prix de vente HT − part du partenaire HT − frais annexes HT**.

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :
- saisir les formations proposées avec chaque partenaire (le « tarif ») et les mouvements (chaque vente) ;
- voir pour chaque mouvement la marge, le taux de marque et le taux de marge, prévus puis réels ;
- un rapport filtrable et exportable (CSV `;`) ;
- une carte dans l'onglet mois/direction des tableaux de bord et un bloc sur l'accueil ;
- des droits dans Rôles et droits.

Non-objectifs (v1) : bons de commande, factures fournisseurs, écritures Sage, lien à une session ou un dossier
(Crm n'importe pas Sessions), TVA (tout est HT), génération de documents PDF.

Anti-objectifs : modifier un devis envoyé ou une facture validée (ils sont figés) ; changer le calcul du « CA signé »
ou du « CA facturé » existants ; un écran complexe — l'utilisateur doit saisir un mouvement en moins d'une minute.

## 3. Approches

1. **Retenue : écran « Partenaires » à part dans le CRM.** Deux tables (formations partenaires, mouvements), lien
   facultatif à un devis. Couvre les deux sens, ne touche à aucune pièce figée, s'ajoute aux tableaux de bord par
   le registre existant.
2. Champs « coût » sur les lignes de devis : marge visible sur le devis, mais pas de revente (le revendeur ne passe
   pas par nos devis) et pas de coût réel (devis figé après envoi). Écartée.
3. Gestion des achats complète (commandes, factures fournisseurs) : trop lourde, recoupe Sage. Écartée.

## 4. Ce qui existe et sert de base

- Fiches entreprises du CRM avec rôles du référentiel `organisation_type` ; « Sous-traitant » existe déjà.
- Tableaux de bord du CRM (lot 1e), onglet `month` ; registre `Crm\Public\DashboardIndicators` et
  `Crm\Dashboard\Indicators` ; filtres `DashboardFilters` (période, DAS, cible, responsable).
- Accueil : `DashboardController` (`resources/js/pages/dashboard.tsx`).
- Devis : `quotes` (module Crm).
- Catalogue : `Catalogue\Trainings` (déjà lu par le CRM).
- Droits à périmètre : `Crm\Permissions`, `Core\Access\Scopes`, `AccessScope` (`own`, `das`, `all`).

## 5. Conception

### 5.1 Rôles des partenaires (référentiel)

- Ajouter la valeur **« Revendeur »** au référentiel `organisation_type` (seeder CAP FORMATION + migration de
  données pour les organismes existants, comme pour « Financeur public »).
- Drapeau `meta.partner` sur les valeurs : `subcontractor` pour « Sous-traitant », `reseller` pour « Revendeur »
  (réglable dans Administration › Référentiels, comme `meta.funder`). Le code ne lit jamais un libellé ni un code :
  il lit le drapeau.
- Une entreprise peut être choisie comme partenaire si elle porte un rôle à `meta.partner`. Le sens d'une
  formation partenaire se choisit à la saisie (proposé d'après le rôle).

### 5.2 Formations partenaires (« tarifs »)

Table `partner_offers` (tenant, RLS, `BelongsToTenant`, UUID v7, suppression logique) :

| Colonne | Rôle |
|---|---|
| `organisation_id` | partenaire (fiche entreprise) |
| `direction` | `subcontracting` \| `resale` (CHECK ; c'est un mode de calcul, pas une liste métier) |
| `label` | nom de la formation (obligatoire ; pré-rempli depuis le catalogue) |
| `training_id` | formation du catalogue, facultative (une formation du sous-traitant peut ne pas y être) |
| `das_id` | DAS (`reference_items`, `ReferenceUsage::register`), pré-rempli depuis la formation |
| `unit_id` | unité de prix, nouveau référentiel `partner_unit` : Jour, Stagiaire, Forfait |
| `unit_price_cents` | prix de vente HT au client par unité (ex. 180 000 = 1 800 €/jour) |
| `share_mode` | `amount` \| `percent` (CHECK) |
| `share_amount_cents` | part du partenaire par unité si `amount` |
| `share_rate_bp` | part du partenaire en points de base (2 500 = 25 %) si `percent` |
| `notes`, `created_by`, `updated_by`, horodatages | |

CHECK : exactement un des deux champs de part renseigné selon `share_mode` ; montants ≥ 0 ; taux entre 0 et 10 000.

### 5.3 Mouvements

Table `partner_sales` (mêmes règles) : une ligne = une vente réalisée avec un partenaire.

| Colonne | Rôle |
|---|---|
| `partner_offer_id` | formation partenaire (FK) ; sens et partenaire en viennent |
| `organisation_id` / `person_id` | client (entreprise ou particulier ; un des deux, CHECK) ; facultatif en revente si le revendeur ne communique pas son client |
| `quote_id` | devis lié, facultatif |
| `invoiced_by` | `us` \| `partner` (CHECK) : qui facture le client final ; toujours `us` en sous-traitance, au choix en revente (proposé par la formation partenaire, colonne du même nom sur `partner_offers`) |
| `performed_on` | date de la prestation (jour de Paris) — date qui compte dans les tableaux de bord |
| `responsible_user_id` | responsable (périmètre `own`) |
| `das_id` | copié de la formation, modifiable (périmètre `das`, filtre DAS) |
| `quantity` | numeric(10,2) > 0 (jours, stagiaires ; 1 pour un forfait) |
| `unit_price_cents` | copié de la formation, modifiable |
| `share_mode`, `share_amount_cents`, `share_rate_bp` | copiés de la formation, modifiables |
| `fees_cents` | frais annexes HT à la charge de CAP FORMATION (0 par défaut) |
| `actual_share_cents` | part réelle, facultative. Saisie selon le cas : facture du sous-traitant ; commission versée (revente facturée par CAP) ; en revente facturée par le revendeur, l'écran demande le **montant reçu** et stocke prix − montant reçu |
| `actual_reference` | n° de la facture du partenaire, facultatif |
| `notes` (`$auditPersonal`), `created_by`, `updated_by`, horodatages | |

Les valeurs copiées à la saisie protègent l'historique : modifier un tarif ne change pas les mouvements passés.

### 5.4 Calculs (un seul service pur, `Crm\Partners\PartnerMargin`, `brick/math`, centimes, demi supérieur)

- Prix de vente = `quantity × unit_price_cents`.
- Part prévue = `quantity × share_amount_cents` (montant) ou `prix de vente × share_rate_bp / 10 000` (%).
- Part retenue = `actual_share_cents` si renseignée, sinon la part prévue.
- **Marge prévue** = prix − part prévue − frais ; **marge réelle** = prix − part réelle − frais (seulement si la part
  réelle est saisie).
- **Taux de marque** = marge ÷ prix × 100 ; **taux de marge** = marge ÷ (part + frais) × 100 (vide si le dénominateur
  est nul). Affichés avec une décimale.
- Exemple de contrôle (test) : 1 500 € de prix, 900 € de part, 100 € de frais → marge 500 €, marque 33,3 %, marge
  50 %.

Rien de calculé n'est stocké (sauf les valeurs copiées) : les montants se calculent en SQL pour les sommes
(rapport, carte) et par le service pour l'affichage, avec un test qui vérifie que les deux concordent.

### 5.5 Écrans (CRM › Partenaires)

Une page `crm/partners` avec deux onglets, en suivant `DESIGN.md` :

- **Mouvements** (onglet par défaut) : filtres période (par défaut le mois), sens, partenaire, client, formation,
  DAS ; tableau : date, sens, partenaire, client, formation, quantité, prix de vente, part du partenaire, frais,
  marge (réelle si connue, sinon prévue, marquée « prévue »), taux de marque ; ligne de totaux ; bouton
  **Exporter** (CSV `;`, droit `crm.export`). Bouton **Nouveau mouvement** : dialogue court (formation partenaire,
  client, date, quantité ; le reste pré-rempli et modifiable, la marge se met à jour en direct). Sur une ligne :
  **Saisir le réel** (part réelle et n° de facture), modifier, supprimer.
- **Formations partenaires** : liste par partenaire (nom, sens, prix/unité, part), ajout/modification/suppression
  (refusée si des mouvements l'utilisent : on la masque plutôt, champ `archived_at`).
- Sur la fiche entreprise d'un partenaire : un bloc « Partenaire » (par le registre `FicheBlocks`) avec ses
  formations et le total des marges de l'année, lien vers la page filtrée.

### 5.6 Tableaux de bord

- Onglet **mois/direction** : carte `crm.partner_margin` « CA partenaires » : somme des marges (réelles sinon
  prévues) des mouvements dont `performed_on` est dans la période ; détail par partenaire ; note « dont X € en
  sous-traitance, Y € en revente » ; filtres DAS et responsable appliqués ; lien « Voir le détail » vers la page
  Mouvements filtrée. Ne modifie pas « CA signé par DAS ». *Choix de conception* : c'est une **marge**, pas un CA
  à additionner aux autres cartes (une sous-traitance liée à un devis accepté est déjà dans « CA signé » pour son
  prix complet, une revente facturée par CAP FORMATION est déjà dans « CA facturé ») ; la formule affichée le dit,
  et la note sépare « facturé par CAP FORMATION » et « facturé par le partenaire ».
- *Choix de conception* : « le tableau de bord » de la demande est lu comme l'**accueil** (bloc ci-dessous) ;
  pas de colonne « Partenaires » dans la page Chiffre d'affaires en v1 (registre `RevenueColumns` possible
  ensuite).
- **Accueil** : bloc « Partenaires ce mois-ci » (si le droit de consultation) : nombre de mouvements, prix de
  vente total, CA de CAP FORMATION, et les 5 derniers mouvements, lien vers la page.

### 5.7 Droits (Rôles et droits)

- `crm.partners.view` « Consulter les partenaires » — à périmètre (`own` = responsable, `das` = DAS du
  mouvement, `all`) ; les formations partenaires sont visibles de tout titulaire du droit.
- `crm.partners.manage` « Gérer les partenaires » — à périmètre pour les mouvements ; créer ou modifier une
  formation partenaire exige le périmètre « Tout ».
- Rôles par défaut : direction et admin « Tout » ; responsable DAS « DAS » ; commercial « Ses fiches ». Aucun test
  sur un nom de rôle dans le code.
- `Route::bind` des mouvements : 404 hors périmètre.

### 5.8 Divers

- Audit : les deux tables dans le journal (notes dans `$auditPersonal`).
- RGPD : un particulier anonymisé garde ses mouvements (montants) ; `notes` vidées (`FicheLinks`). Une fiche liée
  à un mouvement ne se supprime pas définitivement tant que le mouvement existe (suppression logique seulement).
- Démo : quelques formations partenaires et mouvements dans les données de démonstration.
- Documentation : `tms/docs/crm.md` (nouvelle section Partenaires), `admin.md` (référentiels, droits),
  `data-dictionary.md`, `CHANGELOG` [Non publié].

## 6. Laissé au constructeur

Découpage des classes dans `Crm/Partners/`, forme exacte des requêtes de somme, ordre des colonnes du CSV,
textes d'aide, choix des composants shadcn existants, données de démo.
