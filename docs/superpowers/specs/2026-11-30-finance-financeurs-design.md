# Finance › Financeurs : annuaire, règles de facturation, encours

Date : 2026-11-30. Statut : direction validée par l'utilisateur (« oui je valide, lance la construction »).

## 1. But

Aujourd'hui, un financeur n'est qu'une fiche entreprise du CRM choisie sur le financement d'un dossier (`fundings.funder_organisation_id`). Rien ne dit comment il paie, où déposer sa facture, sous quel délai, ni ce qu'il doit.

La page **Finance › Financeurs** donne :

1. un **annuaire** des financeurs publics et des OPCO, pré-rempli à la demande ;
2. les **règles de facturation** de chacun, reportées par défaut sur un nouveau financement et sur ses factures ;
3. l'**encours** de chacun (accordé, facturé, encaissé, reste dû, retard), avec ses dossiers et ses factures.

Hors périmètre : le dépôt automatique sur Chorus Pro et EDOF (futurs connecteurs).

## 2. Modèle

### 2.1 Le financeur reste une fiche du CRM

Un financeur est une **fiche entreprise** qui porte un type d'organisation marqué `meta.funder` (référentiel `organisation_type`, « OPCO » et « Financeur public » chez tous les organismes depuis la migration `2027_01_30_000005`). Aucune table de financeurs séparée : c'est la fiche déjà choisie sur un financement.

Pour distinguer OPCO et financeur public sans lire un code en dur, chaque type financeur reçoit `meta.funder_kind` = `opco` | `public` :

- migration de données, organisme par organisme (`set_config('app.tenant_id', …)`) : `code = 'opco'` → `opco`, `code = 'financeur-public'` → `public` (codes littéraux de la migration d'origine, une seule fois, comme la migration `2027_01_30_000005`) ;
- `CapFormationReferenceSeeder` fait de même pour un nouvel organisme ;
- un type financeur sans `funder_kind` (créé à la main) compte comme `public`.

### 2.2 Règles de facturation : table `funder_profiles` (module Finance)

Une ligne par fiche financeur, créée à la première modification (sans ligne : règles par défaut de l'organisme).

| Colonne | Type | Sens |
|---|---|---|
| `id` | uuid | |
| `tenant_id` | uuid non nul | RLS |
| `organisation_id` | uuid, FK `organisations`, unique (tenant, organisation) | la fiche (Finance ne lit pas `organisations` : FK seulement, comme `cotraitant_id`) |
| `pays_directly` | bool non nul, défaut vrai | paie l'organisme (subrogation) ; faux : rembourse le client |
| `chorus_pro` | bool non nul, défaut faux | dépôt sur Chorus Pro |
| `chorus_siret` | char(14) nul | SIRET de la structure destinataire sur Chorus Pro (sinon celui de la fiche) |
| `chorus_service_code` | varchar(60) nul (comme `invoices.service_code`) | code service Chorus Pro |
| `payment_terms_days` | smallint nul, 0–120 | délai de paiement habituel ; nul : celui de la société émettrice |
| `required_documents` | text nul (≤ 2 000) | pièces à joindre, texte libre (voir § 7, D3) |
| `billing_contact_name` | varchar(200) nul | contact facturation (personnel : `$auditPersonal`) |
| `billing_contact_email` | varchar(255) nul | e-mail de facturation (personnel) |
| `billing_contact_phone` | varchar(30) nul | (personnel) |
| `notes` | text nul | (personnel) |
| `created_by`, `updated_by`, timestamps | | |

Modèle `Finance\Funders\FunderProfile` (`BelongsToTenant`, `Auditable`, alias `funder_profile`). Pas de suppression logique : une ligne de règles n'est pas une fiche métier ; elle disparaît avec la fiche (cascade) et n'est jamais supprimée par l'écran.

## 3. Report des règles

- **Nouveau financement** (Sessions) : Sessions n'importe pas Finance. Nouveau registre `Sessions\Public\FunderDefaults::register(fn (list $orgIds) => array<orgId, array{pays_directly: bool}>)` ; Finance s'y déclare. `FundingRows`/options du dossier exposent `funder_defaults` (financeurs ayant une ligne de règles, une requête) ; à la création d'un financement, choisir une fiche qui a des règles coche ou décoche « Paie directement l'organisme ». La modification d'un financement existant n'est jamais touchée.
- **Facture du financeur** (toute facture dont le destinataire est une entreprise qui a des règles : dossier ou libre) :
  - **échéance** : `InvoiceValidator` prend `payment_terms_days` du financeur, sinon celui de la société ; la mention « Paiement à N jours » du PDF (`InvoicePdf`) suit le même délai (`Funders\PaymentTerms::days($invoice, $company)`) ;
  - **e-mail de facturation** : `InvoiceRecipient::current()` remplace l'e-mail de la fiche par `billing_contact_email` quand il est renseigné : il est figé avec le destinataire à la validation et sert d'adresse par défaut à l'envoi ;
  - **Chorus Pro** : à la création d'un brouillon de facture de dossier pour un financeur (`InvoiceDrafts::create` / `manual`), `service_code` = `chorus_service_code` et `buyer_reference` = n° de prise en charge du financement quand `chorus_pro` est vrai (colonnes existantes, déjà hachées seulement si renseignées) ;
  - **pièces à joindre** : rappel affiché sur la page de la facture (brouillon et émise) quand le destinataire a des règles avec pièces.
- Une facture validée n'est jamais modifiée (déclencheurs inchangés).

## 4. Encours

`Finance\Funders\FunderBalances::of(list $orgIds)` : centimes entiers, **trois requêtes** quel que soit le nombre de financeurs.

- **Accordé** (HT) : Σ des financements `agreed` de la fiche, dossiers hors corbeille et non annulés. Lu par un nouveau service public `Sessions\Public\Billing::agreedByFunders(list $orgIds)` (une requête groupée, montant `numeric` converti en centimes par `Amounts`).
- **Facturé** (TTC) : Σ TTC des factures émises (validées ou envoyées) adressées à la fiche − Σ |TTC| des avoirs validés qui les corrigent.
- **Encaissé** : Σ des affectations de règlements sur ces factures.
- **Reste dû** = facturé − encaissé (la règle de `Balances`).
- **Retard** : Σ des restes dus > 0 des factures dont l'échéance est passée (jour de Paris).
- « Avec encours » = reste dû > 0.

Toutes les factures adressées à la fiche comptent (de financeur ou de contractant, de dossier ou libres) : l'encours est ce que l'entreprise doit à l'organisme.

Détail (page d'un financeur) : ses financements (dossier, état, montant, n° de prise en charge, paie directement), lus par `Billing::fundingsOfFunder($orgId)` ; ses factures et avoirs émis (numéro, date, échéance, TTC, reste dû, retard), 200 au plus, les plus récents d'abord. Un clic ouvre le dossier ou la facture (droits de ces pages inchangés : 404 hors périmètre).

## 5. Annuaire et pré-remplissage

### 5.1 Liste

`Crm\Public\Funders` (nouveau service public du CRM) :

- `types()` : types d'organisation financeurs actifs `{id, label, kind}` ;
- `all(?string $search, ?string $typeId)` : fiches hors corbeille ayant un type financeur, `{id, name, siret, types: [{id, label, kind}]}`, triées par nom. Nombre borné (quelques centaines au plus) : la liste est filtrée et paginée en mémoire par Finance (50 par page) après le calcul groupé des encours ;
- `ensure(string $name, string $kind, User $by)` : fiche existante (même SIRET, sinon même nom comparé sans accents ni casse ni ponctuation — et pour un OPCO, `OfficialOpcos::names`) à laquelle on ajoute le type, sinon nouvelle fiche (statut client, pays FR, type du `kind`) ; renvoie `{id, created: bool}` ;
- `markAsFunder(string $orgId, string $typeId)` : ajoute un type financeur à une fiche existante.

Les écritures passent par le modèle `Organisation` (audit, `created_by`) dans une transaction ; aucune fiche n'est créée en double.

### 5.2 Catalogue

`Finance\Funders\FunderCatalogue` (dans le code, comme `QualiopiReferential`) :

- **Financeurs publics nationaux** : France Travail ; Caisse des dépôts (Mon Compte Formation) ; Agefiph ; FIPHFP ; Transitions Pro ; État (DREETS).
- **Régions** (l'organisme coche les siennes) : les 13 régions métropolitaines et les 5 d'outre-mer.
- **OPCO** : les 11 de `OfficialOpcos` (mêmes libellés).

Règles initiales posées à la création de la ligne de règles (seulement si elle n'existe pas) : `pays_directly` vrai pour tous ; `chorus_pro` vrai pour l'État et les Régions (personnes publiques, facturation électronique obligatoire). Rien d'autre n'est inventé : SIRET, code service, délai et pièces restent vides, à compléter.

### 5.3 Ajouter

Bouton « + Ajouter » : fenêtre à deux onglets.

- **Annuaire** : cases à cocher par groupe (nationaux, régions, OPCO) ; ceux déjà présents sont cochés et grisés « Déjà dans l'annuaire » ; « Ajouter la sélection » appelle `Funders::ensure` pour chacun (une transaction par financeur) et dit combien de fiches ont été créées et combien existaient.
- **Fiche existante** : recherche d'une entreprise du CRM (route `finance.invoices.clients` existante) et choix du type (OPCO / financeur public) → `markAsFunder`.

## 6. Écrans, droits, routes

- Droits (module Finance, **sans périmètre**, comme `finance.payments.manage`) : `finance.funders.view` (consulter l'annuaire et les encours) et `finance.funders.manage` (ajouter, modifier les règles). Défauts : administrateur et direction. Libellés français dans `Permissions::labels()` ; `PermissionSync` les accorde une fois aux rôles existants.
- Menu Finance : « Financeurs » (icône `Landmark`), entre « Règlements » et « À reverser ».
- Routes (`routes/finance.php`) : `GET finance/funders` (liste), `GET finance/funders/{organisationId}` (détail : règles + encours + financements + factures), `PUT finance/funders/{organisationId}` (règles), `POST finance/funders/catalogue` (pré-remplissage), `POST finance/funders` (fiche existante). Un id qui n'est pas un financeur : 404.
- Liste : recherche, filtre Type, case « Avec encours » ; colonnes Nom, Type, Facturé, Reste dû, Retard (rouge quand > 0) ; ligne cliquable vers le détail. Composants shadcn existants (`Table`, `Input`, `Select`, `Checkbox`, `Dialog`, `Tabs`, `Card`), tokens de DESIGN.md, aucune couleur en dur.
- Détail : en-tête (nom, type, lien « Ouvrir la fiche » si l'utilisateur peut la voir), cartes d'encours, formulaire des règles (lecture seule sans `manage`), tableaux Financements et Factures.
- Journal : la ligne de règles est `Auditable` ; le pré-remplissage journalise `finance.funders.prefilled` (nombre créé / existant).

## 7. Décisions prises (sans question à l'utilisateur)

- **D1 — Pas de table de financeurs**, une table de **règles** côté Finance clé sur la fiche : l'identité reste unique dans le CRM, les règles appartiennent à la facturation.
- **D2 — `meta.funder_kind`** plutôt qu'un code de type : règle 7 de CLAUDE.md.
- **D3 — Pièces à joindre en texte libre** : la liste varie d'un financeur à l'autre et n'est qu'un rappel (aucun automatisme ne les joint) ; un référentiel serait du poids sans usage. À revoir si l'envoi Chorus Pro joint un jour les pièces.
- **D4 — Encours en TTC net d'avoirs**, accordé en HT : ce sont les montants déjà affichés sur les financements et les factures ; pas de « reste à facturer » (un financement qui ne paie pas directement n'a pas de facture).
- **D5 — Droits sans périmètre** : l'encours agrège tous les dossiers de l'organisme ; avec un périmètre « Ses fiches », la somme serait fausse ou fuirait.
- **D6 — Aucune donnée réglementaire inventée** dans le catalogue (SIRET, codes service, délais) : seulement noms et deux drapeaux sûrs.
- **D7 — Liste en mémoire** : les financeurs se comptent en dizaines ; tri, filtre « Avec encours » et pagination en PHP après trois requêtes groupées. Test de budget de requêtes (`tms-query-budget`).

## 8. Tests

- `FunderProfiles` : création à la première modification, validation (SIRET 14 chiffres, délai 0–120, e-mail), audit sans valeur personnelle.
- `FunderBalances` : accordé / facturé / encaissé / reste dû / retard sur un jeu de factures, avoirs, règlements ; budget de requêtes constant (1 vs 20 financeurs).
- `Funders::ensure` : pas de doublon (même SIRET, même nom à accents près, nom d'OPCO officiel), type ajouté à une fiche existante.
- Report : `funder_defaults` dans les options du dossier ; échéance de la facture validée au délai du financeur ; e-mail de facturation figé ; `service_code` / `buyer_reference` d'un brouillon Chorus Pro.
- Pages : liste (filtres, « Avec encours »), détail, 403 sans droit, 404 pour une fiche non financeuse ; RLS (un autre organisme ne voit rien).
- Architecture : `ModuleBoundariesArchTest` (Finance ne nomme pas `organisations` ni `fundings` ; Sessions et Crm n'importent pas Finance), `TenancyArchTest`.

## 9. Relecture « builder check »

- *Un module lit-il les tables d'un autre ?* Non : Finance → `Crm\Public\Funders`, `Sessions\Public\Billing`, registre `Sessions\Public\FunderDefaults`. La FK `funder_profiles.organisation_id` est une contrainte, pas une lecture (même cas que `cotraitant_id` sans FK : ici la FK est voulue pour la cascade ; à vérifier contre `ModuleBoundariesArchTest`, qui lit les noms de tables dans le code PHP hors migrations).
- *Tenant et RLS ?* `tenant_id` non nul, `Rls::enable`, `BelongsToTenant`, migration par `pgsql_owner`.
- *Codes en dur ?* Seulement dans la migration de données et le seeder (déjà le cas) ; le code lit `meta.funder` / `meta.funder_kind`.
- *Montants ?* Centimes entiers, sommes SQL d'entiers, `Amounts` pour le `numeric` des financements ; jamais de flottant.
- *Données personnelles ?* Contact et notes dans `$auditPersonal`. Pas d'anonymisation (fiche entreprise, pas une personne) ; la ligne disparaît avec la fiche.
- *N+1 ?* Liste : 1 requête CRM + 1 Sessions + 1 Finance (+ pagination en mémoire). Détail : nombre fixe.
- *Facture figée ?* Les règles ne touchent que brouillons et validation ; rien n'écrit sur une facture validée.
- *Ce qui peut surprendre l'utilisateur* : une fiche ajoutée au catalogue alors qu'une fiche au nom voisin existe (« OPCO Atlas » vs « Atlas ») : la comparaison d'OPCO passe par `OfficialOpcos::names` ; pour les autres, nom normalisé exact. Le résultat dit « créée » ou « déjà présente ».
