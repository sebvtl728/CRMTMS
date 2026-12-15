# Marchés : forfait par session, bons multi-sessions, indemnité d'annulation (MOAIJ)

Date : 2026-12-15. Statut : à valider. Module : `tms/app/Modules/Marches/` (notes : `Marches/CLAUDE.md`).

## 1. Intention

Le MOAIJ (DAS Mobilités professionnelles, CAP FORMATION) est commandé par la CARSAT et les CPAM des départements : 22 sessions par an, en 2 bons de commande (un par semestre, 11 sessions chacun), sur 8 villes. Chaque session accueille de 1 à 14 stagiaires (en arrêt de travail, orientés par les assistantes sociales de la CARSAT) et se facture **16 000 € au forfait, quel que soit le nombre de stagiaires**. Une session annulée par le commanditaire se facture **10 %** (1 600 €).

Le module Marchés facture aujourd'hui à l'heure, à la place ou au forfait **par lot** ; un bon de commande vise **une** session ; une session annulée ne produit rien. Le MOAIJ ne rentre donc pas sans contournement (22 lots, factures à la main).

But : gérer ce type de marché dans Octopus, pour CAP FORMATION et pour tout organisme vendu ensuite, sans code propre au MOAIJ (règle des référentiels paramétrables).

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :
1. Unité de prix « forfait par session » sur un lot : une session réalisée = une quantité due, au prix du lot.
2. Un bon de commande qui couvre **plusieurs sessions** (quantité commandée, sessions rattachées au fil de l'eau).
3. Un destinataire de facture **par bon de commande** (« Facturé à »), par défaut l'acheteur de l'engagement. L'utilisateur ne sait pas encore si la CARSAT seule ou chaque CPAM reçoit les factures : les deux doivent marcher.
4. Une **indemnité d'annulation** : taux par lot ; une session du lot annulée pour un motif « imputable au commanditaire » devient facturable à ce taux.

Non-objectifs (chantiers suivants, séparés) : synthèse de parcours, liasses PDF groupées pour la facturation (synthèses, contrats, attestations, RQTH), contact « assistante sociale » sur la candidature, semaine 0 (réunion + entretiens), paramétrage des valeurs CPAM/Agefiph/MSA et « En arrêt de travail » (simple réglage des référentiels, sans code).

Anti-objectifs : facturer deux fois une même session (par le marché et par les dossiers des stagiaires) ; casser un marché existant à l'heure, à la place ou au forfait par lot ; une constante « MOAIJ », « CARSAT » ou « 10 % » dans le code.

## 3. Approches considérées

- **A. Étendre le module Marchés** (retenue par l'utilisateur) : trois ajouts génériques ci-dessous ; on garde consommation, alertes, bilans, prescripteurs, facturation Finance.
- B. Un dossier « entreprise » par session au forfait, annulations à la main : rien à coder, mais aucun suivi des 22 sessions commandées ni des indemnités.
- C. Un module propre au MOAIJ : écarté (code spécifique, contraire aux référentiels paramétrables, inutile aux autres organismes).

## 4. Conception

### 4.1 Unité « forfait par session »

- Nouvelle valeur `meta.unit = 'session'` de la liste `pricing_unit` (libellé d'origine « Session (forfait) », ajoutée par le seeder comme les autres ; le comportement lit `meta.unit`, jamais le libellé).
- Lot : nouvelle colonne `sessions` (entier ≥ 0, nullable) = nombre de sessions prévues au lot (22). `places` et `hours` restent utilisables (capacité indicative) mais ne pilotent pas le prix d'un lot « session ».
- **Session due** : une session rattachée au lot (`commitment_session_links`) est due (quantité 1) dès la **première minute réalisée** d'une de ses inscriptions qui tiennent une place (`enrolled|confirmed|abandoned`), comme le forfait par lot aujourd'hui. Clé de rapprochement : `lot:<id>:session:<id>:session`. Due une seule fois (dû = 1 − déjà réglé ; un avoir total la rend de nouveau due).
- **Pas de financement par stagiaire exigé** : pour un lot « session », le stagiaire n'a pas à porter un financement rattaché au lot. Les places et la consommation d'un lot « session » comptent les inscriptions des sessions rattachées (états qui tiennent une place), et le montant consommé = sessions dues × prix.
- **Pas de double facturation** : les dossiers des stagiaires d'une session rattachée à un lot « session » ne se facturent pas par Sessions/Finance. Marches les déclare « facturés ailleurs » (registre existant `InvoicedElsewhere`, étendu des financements aux dossiers de ces sessions, ou équivalent que Sessions expose) ; le bloc du dossier dit « Facturé par le marché <n°> ».
- `SessionFunding::plan` / « Inscrire en un geste » : pour un lot « session », aucune proposition de financement (rien à créer).

### 4.2 Bons de commande multi-sessions

- Nouvelle table `commitment_order_sessions` (`tenant_id`, `order_id`, `training_session_id`, RLS) : une session appartient à **un seul** bon vivant (index unique partiel). Les bons existants (`commitment_orders.training_session_id`) sont recopiés dans cette table par la migration ; la colonne d'origine n'est plus lue ensuite (retrait dans une version suivante, comme les tables héritées des livrets).
- Nouveau champ du bon `sessions` (entier ≥ 0, nullable) = nombre de sessions commandées (11). Les sessions se rattachent au fil de l'eau (création du bon ou plus tard), chacune rangée sous le lot du bon comme aujourd'hui (`SessionLinks::attach`, idempotent ; jamais déplacée d'un autre lot).
- Consommation par bon : commandées / rattachées / réalisées (dues) / annulées facturées. Alerte quand les sessions rattachées dépassent les sessions commandées (même famille que les dépassements M2).
- Référence Chorus d'une facture : le n° du bon quand toutes les lignes relèvent d'un même bon (aujourd'hui : d'une même session), sinon le n° du marché.
- Détacher une session d'un bon, supprimer un bon : refusé si une de ses sessions est déjà facturée (même règle que `BillingLocks`).

### 4.3 « Facturé à » par bon

- Nouveau champ du bon `bill_to_organisation_id` (nullable = acheteur de l'engagement). Choix parmi les organisations du CRM (`Crm\Public\Fiches`), comme l'acheteur.
- La facturation (`CommitmentBilling`, familles autres que l'heure comprises) regroupe les lignes par **(lot, destinataire)** : une facture par destinataire ; destinataire = « Facturé à » du bon de la session, sinon l'acheteur. Une session sans bon est facturée à l'acheteur.
- Figé dès qu'une session du bon est facturée (pièce validée) : changer le destinataire exige un avoir, comme le mode de facturation aujourd'hui.

### 4.4 Indemnité d'annulation

- Lot : nouvelle colonne `cancellation_rate` (pourcentage, 0 à 100, deux décimales, nullable = aucune indemnité).
- Liste `cancel_reason` (motifs d'annulation, dossiers et sessions) : nouveau drapeau `meta.billable_cancellation` (« Annulation imputable au commanditaire : facturer l'indemnité »), réglable dans Paramètres comme `force_majeure` ; valeur d'origine ajoutée par le seeder : « Annulée par le commanditaire » cochée.
- **Indemnité due** : session rattachée à un lot « session » avec taux, au statut annulé (`SessionWriter::cancel`) pour un motif coché, et **non due au titre du forfait** (aucune minute réalisée). Quantité 1, prix = prix du lot × taux (centimes, arrondi au plus proche), clé `lot:<id>:session:<id>:cancellation`, libellé « Indemnité d'annulation (10 %) – <session> ». Marches lit le statut et le motif d'annulation par `Sessions\Public\SessionLookup` (à exposer : `cancel_reason_id`, `cancelled_on`), jamais la table.
- Une session annulée garde son lien au lot et au bon (elle compte comme « annulée facturée » dans la consommation du bon).
- Le taux est réglable par lot uniquement pour l'unité « session » (ailleurs, champ masqué et ignoré).

### 4.5 Écrans

- Fiche engagement, lot : unité « Session (forfait) » → champs « Sessions prévues » et « Indemnité d'annulation (%) » ; consommation en sessions (prévues / réalisées / annulées facturées / montant).
- Bon de commande : « Sessions commandées », liste des sessions rattachées (recherche existante des sessions du lot), « Facturé à ».
- Facturation de l'engagement : aperçu groupé par destinataire ; lignes « forfait » et « indemnité ».
- Bloc de session « marches.session » : lot, bon, « Facturé à », et « Indemnité due » si annulée pour un motif coché.
- Design system : `DESIGN.md`, composants existants de `resources/js/components/marches/`.

### 4.6 Bilans et export

- Bilan (M6a) : pour un lot « session », colonnes sessions réalisées / annulées facturées / montant ; la liste nominative ne change pas.
- Export Région (M6b) : non concerné (lots `region_*`).

## 5. Contraintes

- Règles du dépôt (`CLAUDE.md`) : RLS + `tenant_id` sur la nouvelle table, migrations numérotées après la dernière (`ls tms/database/migrations | tail -1`), jouées par `pgsql_owner` ; montants en centimes (`brick/math`) ; jours de Paris ; frontières (`ModuleBoundariesArchTest`) : Marches ne lit Sessions que par `Sessions\Public\*` ; textes en français.
- Requêtes en nombre fixe pour les quantités dues, la consommation et la facturation (skill `tms-query-budget`).
- Audit : création et modification de bon (« Facturé à », sessions) au journal, sans donnée personnelle.
- Docs : `tms/docs/marches.md`, `tms/docs/admin.md` § 28 (unité, motif coché), `tms/docs/data-dictionary.md`, `CHANGELOG.md`, `Marches/CLAUDE.md`.

## 5 bis. Décisions prises après relecture (choix de l'assistant, à vérifier)

1. **Modes de facturation d'un lot « session »** : refusé en mode « Par dossier » (Marches n'y émet rien). En mode « Global par lot » et « Forfait par place » : lignes forfait et indemnité dans la famille des quantités (comme places et forfait), groupées par destinataire. En mode « Avance – acomptes – solde » : acomptes et solde à l'acheteur seul (pas de « Facturé à »), `consumed()` compte forfaits et indemnités.
2. **Bons multi-sessions réservés aux lots « session »** : les bons des autres unités restent « un bon = une session » (`training_session_id`, inchangé, ainsi que `Consumption`, `CommitmentAlerts`, `MarketFundings::reference`). La table `commitment_order_sessions` ne sert qu'aux bons d'un lot « session » ; pas de recopie des bons existants.
3. **Facturé ailleurs** : le registre est `Finance\Public\InvoicedElsewhere` (par financement aujourd'hui). Il est étendu aux **dossiers** : un dossier dont toutes les inscriptions sont dans des sessions d'un lot « session » est entièrement « facturé par le marché » (aucune facture de dossier, quel que soit le financement porté). Un financement de stagiaire rattaché à un lot « session » est ignoré (pas de retour à la logique place/heure).
4. **Prix et taux figés** : prix, unité et `cancellation_rate` d'un lot « session » sont figés dès qu'une ligne forfait ou indemnité du lot est validée (`BillingLocks`) ; un avoir total libère.
5. **Motif « Annulée par le commanditaire »** : drapeau `meta.billable_cancellation` propre à la liste `cancel_reason` (support ReferenceList/ReferenceController comme `force_majeure` pour les abandons) ; ajouté coché par le seeder et, pour les organismes existants, par une migration idempotente (n'ajoute rien si un motif coché existe).

6. **Session commencée puis annulée** (réponse de l'utilisateur : « si c'est commencé c'est facturé ») : le forfait d'une session reste dû dès qu'une minute a été réalisée, même si la session est annulée ensuite et ses inscriptions passées à « annulée » (les minutes réalisées comptent alors quel que soit l'état de l'inscription). L'indemnité n'est due que pour une session annulée **sans aucune minute réalisée** : jamais forfait et indemnité pour la même session.

## 6. Laissé au constructeur

- Forme exacte de l'extension « facturés ailleurs » pour les dossiers (registre Sessions existant à étendre ou nouveau registre public), tant que Sessions n'importe pas Marches.
- Découpage des tâches et ordre (suggestion : 4.1 → 4.2 → 4.3 → 4.4 → écrans).
- Libellés exacts des champs, dans le ton des écrans Marchés existants.
