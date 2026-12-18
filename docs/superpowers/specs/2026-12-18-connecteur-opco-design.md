# Connecteur OPCO (API Convergence) : suivi des contrats d'apprentissage et factures d'échéance

Date : 2026-12-18. Statut : validée par l'utilisateur le 2026-12-18. Modules : nouveau `tms/app/Modules/Connectors/Opco/` (adaptateur), nouveau module métier `tms/app/Modules/Opco/` (orchestration), ajouts dans `Sessions\Public` et `Finance\Public`.

Calendrier : chantier **après le test réel de début décembre** (mémoire projet), lot 1 d'abord.

## 1. Intention

CAP FORMATION est un CFA (Saint-Herblain, Mayenne) qui vise **50 contrats d'apprentissage par an**, en restauration (employeurs relevant surtout d'**AKTO**) et en métiers supports (surtout **OPCO EP** et **Atlas**). Aujourd'hui tout se ressaisit sur le portail de chaque OPCO : contrat (Octopus produit une fiche Cerfa à recopier), factures de chaque échéance, puis pointage des virements.

Les 11 OPCO exposent une API commune, l'« API Convergence » (API CFA Opco). But : qu'Octopus parle à cette API pour **supprimer la double saisie** et **automatiser la facturation des contrats d'apprentissage**, pour CAP FORMATION puis pour tout CFA à qui Octopus sera vendu (argument de vente : le connecteur sert les 11 OPCO).

Choix de l'utilisateur (18/12/2026) : **suivi et factures d'abord** (lot 1), dépôt du contrat ensuite (lot 2), ruptures quand les OPCO les ouvriront (lot 3). Les deux cas de dépôt sont à prévoir : contrat déposé par le CFA mandaté, contrat déposé par l'employeur.

## 2. Ce qui est public sur l'API (recherche du 18/12/2026)

Sources : portail développeur CFADock https://www.cfadock.fr/portail_developpeur (v2.0.0, « En production »), spécification OpenAPI « API CFA Opco » 3.0.4 du 10/11/2026 https://www.cfadock.fr/portail_developpeur/swagger/ApiCfaOpco/v1/swagger.json (copie et notes : dossier de notes partagé `opco-api/`), règles de gestion https://www.cfadock.fr/portail_developpeur/ReglesDeGestion, présentation OPCO 2i du 14/11/2022, article Filiz du 23/07/2026.

**Chemins documentés** (relus dans la spécification) : `GET /v1/status` ; `POST /v1/dossiers`, `POST /v2/dossiers` (Cerfa + convention) ; `GET /v1|v2/dossiers` (par `numeroInterne`, ou `numeroExterne` + `numeroDeca`) ; `GET /v1/dossiers/liste` (50 au plus) ; `GET /v1|v2/dossiers/etats` (tous les dossiers du CFA authentifié, paginé, filtre `dateModification`) ; `POST /v1/conventions` ; `POST /v1/documents` ; `POST /v2/certificats` ; `POST /v2/dossiers/rupture/employeur` ; `POST /v2/dossiers/rupture/finformationcfa` ; `POST /v1/factures` ; `GET /v2/factures/etats` ; `GET /v2/cfakeyinfo`.

**Ce que le lot 1 utilise** :
- `GET /v2/dossiers/etats` : états `TRANSMIS`, `EN_COURS_INSTRUCTION`, `ENGAGE`, `ANNULE`, `REFUSE`, `RUTPURE` (orthographe d'origine), `SOLDE`.
- `GET /v2/dossiers` : `cerfa` (apprenti, employeur, contrat), `engagement` (niveau de prise en charge de la pédagogie), `echeances[]` (`numero`, `codification`, `dateOuverture`, `dateDebut`, `dateFin`, `montantTotal`, `dontMontantPedagogie`, `dontMajorationRqth`, `montantRegle`, `montantEnCoursInstruction`, `siretCfa`), `detailsFacturation`, `engagementsFraisAnnexe[]`.
- `POST /v1/factures` : multipart, `facture` (JSON : `numero`, `dateEmission`, `montantTotal`, `siretEmetteur`, `ibanEmetteur`, `lignes[]` : `numeroDossier`, `numeroDeca`, `numeroEcheance`, `codificationEcheance`, `natureLigne` `PEDAGOGIE|HEBERGEMENT|RESTAURATION|PREMIEREQUIPEMENT|MOBILITE|MAJORATION_RQTH`, `quantite`, `montant`) + `fichier` (PDF).
- `GET /v2/factures/etats` : `etatFacture` (`TRANSMIS`, `EN_COURS_REGLEMENT`, `REGLE`, `BLOQUE`, `REFUSE`, `ANNULE`, `RELANCE`), `referenceVirement`, `dateReglement`, `montantFacture`, `referenceFactureCFA`, `commentaire`.
- `GET /v2/cfakeyinfo` : date d'expiration de la clé CFA.

**Authentification** : OAuth2 *client credentials* (un client par OPCO, **remis à l'éditeur du logiciel**, jeton de 60 min) **et** en-tête `X-Api-Key` (« CFA Key », propre au CFA et à son SIREN, créée sur le portail de chaque OPCO, valable 6 à 12 mois). En-têtes `EDITEUR`, `LOGICIEL`, `VERSION` obligatoires.

**Accrochage au 28/07/2026** : factures chez les 11 OPCO ; Cerfa V2 (Cerfa + convention) en production chez AKTO, Atlas, OCAPIAT, L'Opcommerce, OPCO Mobilités, **OPCO EP** ; ruptures en développement partout.

**Hors API** (Filiz, OPCO 2i) : demandes de pièces complémentaires, courriers de décision, rejets motivés, avenants (non documentés). Dépôt du contrat par le CFA : seulement avec un **mandat de gestion** de l'employeur.

**À obtenir auprès des OPCO** (introuvable publiquement) : URL de production et de recette de chaque OPCO, URL du jeton OAuth, procédure d'habilitation éditeur (client OAuth), environnement de recette. Aucun bac à sable commun n'existe.

## 3. Objectifs, non-objectifs, anti-objectifs

Objectifs du **lot 1** :
1. Configurer l'accès à chaque OPCO (AKTO, OPCO EP, Atlas en premier ; les 11 possibles sans code de plus).
2. **Relier** chaque contrat d'apprentissage d'Octopus à son dossier OPCO, qu'il ait été déposé par le CFA ou par l'employeur.
3. **Lire** l'état du dossier, la prise en charge (engagement) et l'échéancier de l'OPCO, et les tenir à jour.
4. **Facturer chaque échéance** de l'OPCO dans Octopus (facture inaltérable de Finance) et la **transmettre** par l'API.
5. **Suivre** l'état de chaque facture transmise et **enregistrer le règlement** quand l'OPCO a viré.
6. Dire ce qui demande une action : échéance ouverte non facturée, facture bloquée ou refusée, dossier refusé ou annulé, clé CFA qui expire, dossier non relié.

Non-objectifs du lot 1 (lots suivants, conçus à part) :
- Lot 2 : dépôt du Cerfa et de la convention (`POST /v2/dossiers`) pour les contrats sous mandat ; il demande de compléter la saisie du contrat (une vingtaine de champs « à compléter » de la fiche Cerfa : NIR, nationalité, rémunération, durée hebdomadaire, UAI, effectif, type d'employeur…) et d'enregistrer le mandat.
- Lot 3 : ruptures (`/v2/dossiers/rupture/*`) dès que les OPCO visés les ouvrent.
- Frais annexes (hébergement, restauration, premier équipement, mobilité) : lus et affichés au lot 1, facturés plus tard.
- Contrats de professionnalisation et plan de développement des compétences (portails propres des OPCO, hors API).
- Demandes de pièces, courriers de décision : restent hors canal.

Anti-objectifs :
- Facturer deux fois une échéance (par l'API et par la facturation ordinaire du dossier, ou deux transmissions).
- Un secret dans le dépôt, un secret en clair en base ou dans un journal.
- Un nom d'OPCO, une URL ou un montant codé en dur dans le métier (l'OPCO est une fiche financeur du CRM ; ses accès sont un réglage).
- Une donnée personnelle de l'apprenti dans `audit_logs`, les journaux ou `connector_runs`.
- Un appel à l'API pendant une requête web qui bloque l'écran (tout passe par des jobs, sauf « Tester la connexion » et l'aperçu de l'appairage manuel, délai 10 s, ajouté au plan d'implémentation).

## 4. Approches considérées

- **A. Suivi et factures d'abord, dépôt ensuite** (retenue par l'utilisateur) : le lot 1 sert 100 % des contrats (relier un dossier déposé par l'employeur marche aussi), rapporte tout de suite (factures, règlements), et ne dépend pas de la saisie complète du Cerfa.
- B. Dépôt du contrat d'abord : supprime la saisie la plus pénible, mais seulement pour les contrats sous mandat ; premier lot le plus lourd (champs Cerfa, mandat, erreurs de validation) ; la facturation attend.
- C. Tout en une livraison : une seule recette par OPCO, mais gros chantier tardif et risqué.

## 5. Conception du lot 1

### 5.1 Découpage en modules

- **Adaptateur `Connectors\Opco`** (règle 5 : tout logiciel externe derrière un adaptateur isolé) : client HTTP de l'API (jeton OAuth, en-têtes, pagination, multipart), objets de données en entrée et en sortie, traduction des erreurs en messages français. Il **n'importe aucun module métier** (`ModuleBoundariesArchTest`).
- **Module métier `Opco`** (nouveau, `tms/app/Modules/Opco/`, avec sa note `CLAUDE.md`) : tables de suivi, appairage, synchronisation, émission et transmission des factures, écrans. Il n'atteint les autres modules que par leurs services publics : `Sessions\Public\*` (dossier, financement, contrat d'alternance déclaré par Admissions dans `Paperwork`), `Finance\Public\*` (facture d'échéance, PDF archivé, règlement), `Crm\Public\Funders` / `Fiches` (l'OPCO est une fiche financeur), et `Connectors\Opco`. **Aucun module n'importe `Opco`** ; il se déclare dans les registres existants (`DossierBlocks`, `InvoicedElsewhere`, « À traiter », etc.). Ajouter `Opco` à `ModuleBoundariesArchTest`.
- Pourquoi pas dans Admissions : le point d'ancrage est le **financement OPCO du dossier** (créé à la création du dossier depuis la candidature, `DossierCreation`), et la facturation est celle du dossier ; Admissions n'est importé par personne et n'atteint pas Finance.

### 5.2 Configuration (Administration › Connecteurs)

- **Un connecteur par OPCO**, clé `opco_<code>` (ex. `opco_akto`, `opco_ep`, `opco_atlas`) : une classe de base abstraite porte tout le code, et **onze sous-classes** d'une ligne ne donnent que `key()` et `label()` (`ConnectorRegistry` indexe chaque classe par sa clé statique, `Connectors/Core/ConnectorRegistry.php:24`). Les codes et libellés suivent `Crm\Public\Funders::officialOpcos()` (`Crm/Public/Funders.php:145`) ; `FunderCatalogue` (Finance) est interdit à Connectors. Aucune URL en dur.
- Réglages (non secrets) : URL de l'API, URL du jeton OAuth, portée (`scope`), fiche financeur OPCO liée (id de la fiche CRM ayant le type OPCO). Secrets (chiffrés, `ConnectorConfig::secrets`, jamais renvoyés à l'interface) : `client_id`, `client_secret`, `cfa_key`.
- Par **société** de l'organisme (`connector_configs.company_id`) : une clé CFA est liée à un SIREN ; un organisme à deux sociétés (deux SIREN) a deux configurations. L'IBAN émetteur est celui de la société (`Core\Companies\Company::iban`).
- **Établissements** (décision de l'utilisateur, 18/12 : CAP FORMATION a deux établissements, Saint-Herblain et Mayenne, chacun son SIRET) : nouvelle table `company_establishments` dans `Core\Companies` (`company_id`, libellé, SIRET, adresse ; UAI pour le lot 2), saisie dans Administration › Sociétés ; le SIRET de la société reste celui du siège. **SIRET émetteur d'une facture d'échéance = `siretCfa` de l'échéance OPCO** (l'OPCO sait quel établissement forme l'apprenti), accepté seulement s'il est celui d'un établissement (ou du siège) de la société ; sinon le brouillon est bloqué avec « SIRET <n> inconnu : ajoutez l'établissement dans Administration › Sociétés ». Aucun rattachement des sessions à un établissement au lot 1. Le PDF de la facture porte l'établissement émetteur.
- En-têtes `EDITEUR` = « Octopus-ERP », `LOGICIEL` = « Octopus-ERP », `VERSION` = version installée (`VERSION` du dépôt) : constantes de l'adaptateur (ce ne sont pas des listes métier).
- **Tester la connexion** (`Connector::test`) : jeton OAuth, `GET /v1/status`, puis `GET /v2/cfakeyinfo` ; affiche la date d'expiration de la clé CFA.
- `HostPolicy` s'applique (pas d'adresse interne ; adresses épinglées).
- Le client OAuth est remis par l'OPCO à l'éditeur (le propriétaire d'Octopus) : il est saisi par l'administrateur de chaque installation comme les autres secrets (règle 2 : rien dans le dépôt ni dans l'installateur). Voir § 8 (risque).

### 5.3 Données (nouvelles tables du module `Opco`, toutes `tenant_id` + RLS + `BelongsToTenant`, skill `tms-new-table`)

- **`opco_dossiers`** : un dossier OPCO relié à **un financement** de Sessions (`funding_id` unique, sans FK inter-module si la règle du dépôt l'impose, comme `commitment_id`) ; `connector_key` (quel OPCO) ; `numero_interne`, `numero_externe`, `numero_deca` ; `etat` (texte de l'API) ; `engagement_cents` ; `linked_by` (`auto` | `manual`) ; `synced_at` ; `last_error`. Données de l'apprenti **non copiées** (relues de l'API à l'affichage ou depuis le CRM).
- **`opco_instalments`** : échéances de l'OPCO par dossier OPCO : `numero`, `codification`, `opens_on`, `starts_on`, `ends_on`, `total_cents`, `pedagogy_cents`, `rqth_cents`, `paid_cents`, `pending_cents` ; unique (`opco_dossier_id`, `numero`). Réécrites à chaque synchronisation (l'OPCO fait foi) ; une échéance déjà facturée qui change de montant lève une alerte, jamais une correction silencieuse.
- **`opco_invoice_transmissions`** : une transmission d'une facture Finance validée : `invoice_id`, `opco_dossier_id`, `instalment_numero`, `status` (`pending` | `sent` | `failed`), `numero_interne_facture` (rendu par l'OPCO), `etat` (état OPCO), `reference_virement`, `paid_on`, `opco_comment`, `connector_run_id`. Unique sur (`invoice_id`) : une facture ne part qu'une fois ; une facture refusée se corrige par un avoir et une nouvelle facture.
- Montants en **centimes entiers** (`brick/math`) ; l'API parle en nombres décimaux : conversion à la frontière de l'adaptateur, arrondi interdit (un montant à plus de deux décimales est une erreur).

### 5.4 Relier un contrat à son dossier OPCO (appairage)

- **Automatique** (job de synchronisation) : `GET /v2/dossiers/etats` liste tous les dossiers du CFA authentifié (déposés par le CFA **ou par l'employeur** avec ce CFA) ; pour chaque dossier non relié, `GET /v2/dossiers` et rapprochement avec les financements OPCO non reliés du même OPCO sur les critères de l'appairage : **nom, prénom, date de naissance de l'apprenti, SIRET de l'employeur, date de début du contrat** (lus par `Sessions\Public\Paperwork` et `Crm\Public`). Relié seulement si **exactement un** financement correspond ; sinon « À traiter : dossier OPCO à relier ».
- **Manuel** (bloc OPCO du dossier) : saisir le numéro du dossier OPCO (externe) et le numéro DECA ; Octopus lit le dossier et montre l'apprenti, l'employeur et les dates **avant** de relier (contrôle visuel), puis relie. « Délier » possible tant qu'aucune facture n'a été transmise.
- Le financement relié reçoit le numéro de prise en charge (`agreement_number` = numéro externe), le montant (engagement) et l'état « Accordé » quand l'OPCO dit `ENGAGE`, « Paie directement l'organisme » coché. **Service public de Sessions à créer** (rien n'existe pour mettre à jour un financement depuis un autre module) : il passe par `FundingWriter` sous le verrou du dossier et respecte `BillingGuards` (`FUNDER_LOCKED`).
- **Reste à charge de l'employeur** (choix du concepteur, à vérifier) : par défaut l'employeur ne doit rien, l'OPCO paie l'engagement. Si le prix du dossier dépasse l'engagement, la différence resterait due au contractant par la facturation ordinaire : le bloc OPCO l'affiche en alerte (« prix du dossier ≠ prise en charge »), sans corriger le prix tout seul. La participation obligatoire de l'employeur (750 €, diplômes de niveau 6 et plus) ne concerne pas les titres actuels de CAP FORMATION (niveaux 3 à 5) : hors lot 1.
- **Financement déjà facturé** par la voie ordinaire avant l'appairage : l'appairage est refusé avec le message « Ce financement a déjà une facture : faites un avoir avant de le relier à l'OPCO » (choix du concepteur : jamais de bascule silencieuse).

### 5.5 Synchronisation

- Commande planifiée `tms:opco:sync` (`ForEachTenant`, chaque configuration OPCO active) : dossiers modifiés depuis la dernière synchronisation (`dateModification`), appairage, échéances, états des factures (`GET /v2/factures/etats`, `dateModification`). Fréquence : toutes les heures en journée (choix du constructeur, à ajuster selon les quotas que les OPCO donneront).
- Bouton « Actualiser » sur le bloc OPCO (job, pas d'appel synchrone).
- Chaque appel est journalisé dans `connector_runs` (`ConnectorRun::track`, secrets masqués) **sans donnée personnelle** dans `summary` / `error` (numéros de dossier seulement).
- Jobs `TenantAwareJob`, réessais exponentiels sur 5xx et 429, pas de réessai sur 400/401/403 (alerte de configuration à la place).
- Clé CFA : alerte 30 jours avant expiration (`cfakeyinfo`), puis à l'expiration (403).

### 5.6 Facturer une échéance

- **Contrats déjà en cours au premier branchement** (recommandé par le concepteur, confirmé par l'utilisateur le 18/12) : chaque configuration OPCO porte une **date de bascule** ; une échéance ouverte avant cette date n'est jamais proposée à la facturation. En plus, une échéance dont `montantRegle` ou `montantEnCoursInstruction` est > 0 est tenue pour déjà facturée (sur le portail) et affichée « Facturée hors Octopus ». L'utilisateur peut aussi marquer une échéance « Facturée sur le portail ».
- Un financement relié à un dossier OPCO est **facturé par échéances OPCO** : Opco le déclare « facturé ailleurs » (registre `Finance\Public\InvoicedElsewhere`, comme Marches) pour que la facturation ordinaire du dossier (`Invoices\Due`) ne le facture pas.
- Quand une échéance est **ouverte** (`dateOuverture` ≤ aujourd'hui, jour de Paris) et non facturée, Opco crée un **brouillon** de facture au financeur par un nouveau service `Finance\Public`. **Nature de la pièce** (choix du concepteur) : une **facture de dossier** (`origin = dossier`, `dossier_id` renseigné, destinataire = l'OPCO), pas une pièce sans dossier comme `CommitmentInvoices` (`Finance/Public/CommitmentInvoices.php:53`, qui exige le périmètre « Tout ») : elle apparaît sur le dossier, dans le CA et les tableaux par DAS, et suit le périmètre du dossier. Les références OPCO (dossier, échéance) vont dans les lignes et une mention, pas dans de nouveaux champs hachés (pas de nouvelle version d'`Integrity`). Un brouillon par (financement, échéance) (`draft_key` = codification de l'échéance) ; lignes calculées : « Pédagogie » (`dontMontantPedagogie`) et, s'il y a lieu, « Majoration RQTH » (`dontMajorationRqth`), au montant **donné par l'OPCO** ; TVA selon le réglage de l'organisme (formation exonérée) ; référence du dossier OPCO et de l'échéance sur le PDF.
- La validation reste celle de Finance (`InvoiceValidator`, numérotation, PDF archivé, journal chaîné) : rien ne change pour l'inaltérabilité. Un utilisateur valide (pas de validation automatique au lot 1).
- Une fois validée, la facture est **transmise** par Opco (job après commit). **Registre Finance à créer** : `InvoiceValidator` ne prévient aucun module après validation (seul `CommitmentDueCheck` est appelé, avant) ; un registre `Finance\Public` « après validation » (appelé après commit, valeurs simples : id de facture, dossier, destinataire) permet à Opco de mettre la transmission en file. PDF lu depuis l'archive vérifiée (`pdf_sha256`) par un service `Finance\Public`, JSON construit depuis la facture figée (numéro, date, montant TTC, SIRET et IBAN de la société, une ligne par ligne de facture avec dossier, numéro DECA, échéance, codification, nature). Bouton « Transmettre à l'OPCO » si l'envoi a échoué ; jamais d'envoi par e-mail en plus.
- Un avoir sur une facture transmise : pas d'endpoint d'avoir documenté ; l'avoir reste dans Octopus et une alerte dit de régulariser sur le portail de l'OPCO (**à obtenir auprès des OPCO** : traitement d'un avoir par l'API).

### 5.7 Règlements

- Quand une transmission passe à `REGLE` avec `referenceVirement` et `dateReglement`, Opco **enregistre le règlement** par un service `Finance\Public` sur `Payments` : payeur = l'OPCO, montant = montant réglé de la facture, date = `dateReglement`, référence = `referenceVirement`, mode = valeur « Virement » du référentiel `payment_method` (choisie dans les réglages du connecteur, jamais un code en dur). Plusieurs factures réglées par un même virement = un règlement réparti.
- Un montant réglé différent du montant facturé : règlement enregistré pour le montant réglé, alerte « écart de règlement » (l'écart reste dû, à traiter par l'utilisateur).
- Un règlement saisi à la main avant la synchronisation (même référence de virement) n'est pas doublé.

### 5.8 Écrans

- **Bloc « OPCO » sur la page du dossier** (registre `Sessions\Public\DossierBlocks`), pour chaque financement OPCO : état du dossier OPCO (libellé français), numéros, engagement, tableau des échéances (dates, montant, état : à venir / ouverte / facturée / transmise / réglée), factures transmises et leur état, dernière synchronisation, erreurs ; actions : Relier / Délier, Actualiser, Créer le brouillon de l'échéance, Transmettre. Suit `DESIGN.md`.
- **« À traiter »** : dossier OPCO à relier, échéance ouverte non facturée, facture bloquée / refusée / relancée, écart de règlement, dossier refusé / annulé / rompu, clé CFA bientôt expirée ou invalide.
- **Page de suivi** Finance › Apprentissage OPCO (optionnelle au lot 1, au choix du constructeur si le temps manque) : tous les dossiers OPCO, filtres par OPCO et état, montants engagés / facturés / réglés.
- Libellés français des états OPCO dans l'adaptateur (`ENGAGE` → « Engagé », `RUTPURE` → « Rompu », etc.).

### 5.9 Droits

- Configurer : droit existant des connecteurs (administration).
- Voir le bloc OPCO : droit de voir les financements du dossier (même périmètre).
- Relier / délier / actualiser : droit de modifier les financements du dossier.
- Créer un brouillon, transmettre : droits de facturation de Finance (`finance.invoices.*`) ; règlements automatiques : `Payments::record(User $by, …)` exige un utilisateur (`Finance/Payments/Payments.php:52`) ; choix du concepteur : rendre l'auteur facultatif dans un service `Finance\Public` dédié (colonne `created_by` déjà nullable), le journal disant « Synchronisation OPCO ». Pas de compte système.
- Ne pas toucher `app/Modules/Core/Access` ni `resources/js/pages/admin/roles` pendant le chantier « Rôles et droits » en cours : les nouveaux droits éventuels se déclarent par le registre du module (`Permissions.php` du module), comme Admissions.

### 5.10 RGPD et sécurité

- Données de l'apprenti lues de l'API : jamais stockées hors de ce qui est listé au § 5.3, jamais dans les journaux. Anonymisation : `opco_dossiers` ne porte pas de donnée personnelle ; une personne anonymisée garde ses numéros de dossier (pièces comptables, 10 ans).
- Secrets chiffrés (`encrypted:array`), masqués dans l'audit et les erreurs (`ConnectorRun::sanitise`) ; le jeton OAuth en cache **préfixé par le tenant** (règle 8), durée < 60 min, jamais journalisé.
- Données de la recette : jamais de vraie donnée d'apprenti dans les tests ; un faux serveur de l'API (`Http::fake`) bâti sur les exemples de la spécification.

### 5.11 Tests (TDD, Pest)

- Adaptateur : jeton, en-têtes obligatoires, pagination, multipart, conversion décimal ↔ centimes, traduction des erreurs 400/401/403/404/5xx, sur `Http::fake` à partir des schémas de la spécification 3.0.4.
- Appairage : un, zéro, plusieurs candidats ; contrat déposé par l'employeur.
- Facturation : brouillon par échéance, jamais deux, financement retiré de la facturation ordinaire, transmission unique, avoir.
- Règlement : un virement pour plusieurs factures, écart, doublon évité.
- Frontières (`ModuleBoundariesArchTest`), requêtes bornées pour le bloc et la page (`tms-query-budget`), RLS.
- Recette réelle : OPCO par OPCO, avec un vrai client OAuth et une vraie clé CFA (§ 7).

## 6. Lots suivants (pour mémoire, conçus plus tard)

- **Lot 2, dépôt du contrat** : compléter la saisie du contrat (champs du Cerfa et règles de gestion CFADock), enregistrer le mandat de gestion de l'employeur, `POST /v2/dossiers` (OPCO en V2) ou `POST /v1/dossiers` + `POST /v1/conventions`, pièces par `POST /v1/documents`, retour du numéro → appairage direct ; la fiche Cerfa PDF reste pour les contrats sans mandat.
- **Lot 3, ruptures** : `rupture/employeur` et `rupture/finformationcfa` quand AKTO, OPCO EP et Atlas les ouvrent.
- Frais annexes, certificats de réalisation (`/v2/certificats`, l'Afdas seulement aujourd'hui), participation obligatoire de l'employeur (`FACTURE_PARTICIPATION_OBLIGATOIRE`).

## 7. Démarches hors code (à lancer tôt, par l'utilisateur)

1. Demander à **AKTO, OPCO EP et Atlas** (contacts de la page « Contacts » de CFADock) : l'habilitation d'Octopus-ERP comme **éditeur** (client OAuth), les **URL** de recette et de production, l'URL du jeton, un **environnement de recette**, les quotas d'appel, le traitement d'un avoir.
2. CAP FORMATION crée sa **clé CFA** sur le portail de chaque OPCO (AKTO : procédure à confirmer, le mode opératoire de janvier 2025 la disait en attente).
3. Recette OPCO par OPCO avant toute mise en production.

## 8. Risques

- **Habilitation éditeur** : si un OPCO tarde ou refuse, le connecteur de cet OPCO attend ; le reste marche.
- **Client OAuth éditeur dans chaque installation** : chaque serveur client d'Octopus porte le client OAuth de l'éditeur (saisi par l'administrateur, chiffré). À confirmer avec les OPCO que c'est admis (sinon : un client par CFA, ou un relais hébergé par l'éditeur, hors lot 1).
- **Écart entre OPCO** : même norme, mises en œuvre différentes (Filiz) ; d'où la recette par OPCO et des erreurs traduites sans masquer le message de l'OPCO.
- **Évolutions de la norme** au 1er janvier 2027 (notes de version) : l'adaptateur vise la version 3.0.4 ; suivre les notes de version.

## 9. Laissé au constructeur

Nom exact des classes et des services publics, fréquence de synchronisation, forme de la page de suivi, ordre des tâches du plan, libellés français des états, détail des messages d'erreur.
