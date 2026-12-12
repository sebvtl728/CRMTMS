# Marchés M4 : facturation au marché — conception

Date : 2026-12-11. Statut : **validé par l'utilisateur le 2026-12-12** (relu par un constructeur ; réponses du 2026-12-12 intégrées).

Cadrage : `2026-12-10-region-marches-publics-cadrage.md` (§ 6 « M4 »). Incréments précédents : M1 `2026-12-10-marches-m1-socle-design.md`, M2 `2026-12-10-marches-m2-bons-de-commande-design.md`, M3 `2026-12-11-marches-m3-appels-d-offres-design.md`.

## 1. Intention

CAP FORMATION facture la Région selon le mode prévu par chaque marché ou convention : par dossier, globalement par lot (heures réalisées × prix), au forfait par place, ou par échéancier (avance, acomptes, solde). Aujourd'hui seule la facture par dossier existe, et elle ne connaît pas le marché. M4 permet de facturer chaque engagement selon son mode, sans jamais facturer deux fois la même part, avec les références que Chorus Pro attend.

**Succès** : depuis la page d'un engagement, le responsable produit le brouillon de la facture due (période, échéance ou solde) ; Finance le valide, l'envoie et suit son règlement comme toute facture ; la part Région d'un dossier rattaché n'apparaît plus « à facturer » sur le dossier.

## 2. Décisions de l'utilisateur (2026-12-11)

| Question | Réponse |
|---|---|
| Part Région d'un dossier rattaché à un marché facturé globalement | **Retirée du dossier** : un financement rattaché à un lot d'un engagement dont le mode n'est pas « par dossier » ne se facture plus sur le dossier ; le dossier affiche « Facturé au marché ». Les autres parts (stagiaire, OPCO, entreprise) ne changent pas. |
| Lot payé à l'heure | **Par période, une ligne par session** : heures réalisées sur la période × prix unitaire ; seules les heures pas encore facturées ; annexe PDF des stagiaires et de leurs heures. |
| Lot payé à la place | **À l'entrée, place entière** : une place est due dès que le stagiaire financé est entré ; un abandon ne change rien ; un prorata se corrige à la main sur le brouillon. |
| Avance – acomptes – solde | **Échéances saisies, solde sur le réalisé** : échéances (date, montant ou % du montant maximum) saisies sur l'engagement ; chacune devient une facture le jour venu ; solde = consommé réel plafonné au montant maximum − échéances facturées ; négatif → avoir proposé. |
| Groupement | **Selon le rôle de CAP** : mandataire → CAP facture tout, lignes des co-traitants marquées co-traitées (reversement par la co-traitance existante) ; co-traitant → CAP ne facture que sa part. |
| N° d'engagement Chorus Pro | **N° du bon de commande, sinon du marché** ; modifiable sur le brouillon ; n° du marché en clair sur la facture. |
| Où facturer | **Approche A : depuis l'engagement** (bouton « Facturer » sur la page de l'engagement ; brouillon créé dans Finance). |
| Baisse d'une quantité à la main sur un brouillon (prorata) | **Abandonnée, réglée** : la quantité calculée compte comme facturée ; la différence n'est jamais reproposée. |
| Facture de marché validée puis financement détaché ou retour au mode « par dossier » | **Changement refusé** (message français) tant qu'une facture de marché validée, non entièrement annulée par avoir, couvre ce financement. |
| Financement « en attente » | **Seulement les financements accordés** sont facturés ; les autres sont signalés (« X stagiaires non facturés : financement en attente »). Places et consommation de M1/M2 inchangées. |
| Stagiaire « entré » (lot à la place) | **Première heure réalisée** ; la facture reprend tout ce qui est dû à la date du jour. |

## 3. Buts, non-buts, anti-buts

**Buts** : les quatre modes de `commitment_billing_mode` (`meta.billing` = `dossier`, `lot_hours`, `per_place`, `schedule`) ; aucune double facturation (ni entre dossier et marché, ni d'une période à l'autre) ; références Chorus Pro reprises ; groupement géré.

**Non-buts** : dépôt automatique sur Chorus Pro (connecteur futur) ; bilans et export Région (M6) ; prorata automatique d'une place ; facturation des marchés depuis « À facturer » de Finance (approche C écartée pour l'instant).

**Anti-buts** : un deuxième moteur de facture (numéro, PDF, journal, immuabilité restent ceux de Finance) ; un mode ou une unité reconnus par leur code ou leur libellé (toujours `meta`) ; Finance qui lit les tables de Marchés ou Marchés celles de Finance ; un montant en flottant.

## 4. Approches

- **A — facturé depuis l'engagement (retenue)** : Marchés calcule ce qui est dû et demande à Finance un brouillon (origine `commitment`) par un service public de Finance. Le brouillon se relit, se modifie et se valide dans Finance comme une facture libre. Le responsable voit tout sur l'engagement.
- **B — facturé depuis Finance** (écartée) : un seul endroit pour la comptabilité, mais Finance devrait connaître les règles des marchés et le responsable ne voit pas sa facturation.
- **C — les deux** (écartée pour l'instant) : environ un quart de travail en plus ; pourra s'ajouter sans rien casser.

## 5. Conception

### 5.1 Frontière Finance ↔ Marchés

Aujourd'hui aucun module n'importe Marchés et Finance n'a pas de service public. M4 ajoute :

- **`Finance\Public\CommitmentInvoices`** (appelé par Marchés) : créer un brouillon d'origine `commitment` (société, destinataire = acheteur, `buyer_reference`, `service_code`, mention du n° de marché, période, lignes avec quantité, prix unitaire, TVA, `cotraitant_id` éventuel, clé de rapprochement), lire l'état des pièces d'un engagement (brouillon, validées, avoirs, montants) et les quantités déjà réglées par clé de rapprochement (pièces validées, avoirs déduits). **Nouveau** : `Ledger` ne connaît ni quantités ni clés (il somme par dossier les lignes calculées) ; une colonne de clé et une quantité exacte (minutes pour les heures, `quantity` étant `numeric(10,2)`) sont ajoutées à `invoice_lines`.
- **Registre `Finance\Public\InvoicedElsewhere`** (déclaré par Marchés dans `boot()`) : `register(fn (list<string> $fundingIds): list<string>)` renvoie les financements facturés ailleurs. `Due` le consulte (requête groupée) pour exclure ces parts.
- **Registre `Finance\Public\CommitmentReferences`** (déclaré par Marchés) : pour un financement, le n° de marché, de lot et de bon de commande à reporter sur une facture de dossier (5.3) — Finance ne peut pas les lire autrement.
- **Registre `Finance\Public\CommitmentDueCheck`** (déclaré par Marchés) : appelé par `InvoiceValidator` pour une pièce d'origine `commitment` ; Marchés recalcule sous verrou de l'engagement et refuse si les quantités ont été réglées entre-temps. Ordre des verrous : brouillon → engagement (par le rappel) → `invoice_sequences` → journal.
- **`Sessions\Public`** : une lecture des heures réalisées **cumulées jusqu'à un mois** par inscription (en nombre fixe de requêtes) ; `RealisedHours` ne lit aujourd'hui qu'un mois ou tout.
- `ModuleBoundariesArchTest` : Marchés peut importer `Finance\Public\*` ; Finance n'importe jamais Marchés ; Sessions, Crm, Catalogue, Core, Connectors toujours sans Finance ni Marchés.

### 5.2 Part retirée du dossier

- Un financement est « facturé au marché » quand il est rattaché à un lot (M1 `commitment_funding_links`) d'un engagement dont le mode n'est pas `dossier`.
- Seuls les financements **accordés** sont concernés (décision 2026-12-12).
- **Règle de calcul** : sa part reste dans la répartition du dossier (le contractant n'absorbe **jamais** la part Région) mais n'est plus due sur le dossier : `Due` la marque « Facturé au marché » (montant visible, pas de brouillon possible). Le drapeau est posé **avant** `BillingCalculator::cumulative` (dans `DueBatch` et `InvoiceDrafts::recipientOf`), pour que les avances suivent la même règle.
- Le mécanisme existant le plus proche (financement « externe ») garde la part dans la répartition mais **propose un avoir** de ce qui a déjà été facturé et ajoute « Part réglée par … » sur la facture du contractant (`Due.php`) : M4 ajoute une exception — pas d'avoir proposé pour une part facturée au marché, mention « Facturé au marché n° … ».
- Une facture de dossier déjà validée pour ce financement reste valable ; Marchés la déduit des quantités globales et du solde (voir 5.6).
- **Sens inverse** : détacher le financement, changer son lot ou repasser l'engagement en mode `dossier` est **refusé** tant qu'une facture de marché validée (non annulée par avoir) le couvre.
- Changer le mode d'un engagement, rattacher ou détacher un financement change la part due au prochain calcul ; aucun brouillon ouvert n'est modifié en silence : un brouillon de dossier devenu sans objet est signalé et ne se valide plus (re-contrôle du dû à la validation, déjà en place).

### 5.3 Mode « par dossier »

Rien ne change dans le calcul. Sur une facture de dossier à l'acheteur d'un engagement par dossier : `buyer_reference` = n° du bon de commande de la session s'il existe, sinon n° du marché ; mention « Marché n° … – lot … » sur le PDF. Si le profil financeur n'est pas Chorus, seule la mention est ajoutée. Le n° de prise en charge garde sa place de mention s'il diffère.

### 5.4 Mode « global par lot » (lots à l'heure)

- « Facturer une période » : mois de Paris de début et de fin (au plus le mois en cours). Mon arbitrage : comme Finance, seuls les **mois clôturés** d'émargement sont repris ; un mois ouvert est signalé et part sur la facture suivante.
- Une facture **par lot** ; une ligne **par session** du lot : quantité = heures réalisées des places financées du lot (même définition que M2 `FundedEnrolments` + `RealisedHours`) cumulées jusqu'à la fin de la période **moins** heures déjà facturées pour cette session et ce lot ; prix = prix unitaire du lot ; libellé = session, dates, nombre de stagiaires.
- Calcul **cumulatif** : une heure saisie en retard ou corrigée part sur la facture suivante ; une baisse donne une ligne négative (ou un avoir si la facture n'a plus que du négatif). Une quantité baissée à la main sur le brouillon compte comme **réglée en entier** : la clé enregistre la quantité calculée, pas la quantité facturée.
- Annexe PDF jointe à la pièce figée : stagiaires (nom, prénom), heures facturées par session. Données personnelles : l'annexe est archivée avec la facture (conservation 10 ans comme la pièce).
- Lot dont l'unité (`meta.unit`) n'est pas `hour` dans un engagement « global par lot » : traité comme le mode de son unité (`place` → 5.5 ; `flat` → une ligne forfait unique, une fois).

### 5.5 Mode « forfait par place »

- Une place est due quand le stagiaire financé (financement accordé) du lot est **entré** : au moins une heure réalisée (décision 2026-12-12). Pas de période : la facture reprend tout ce qui est dû à la date du jour.
- Ligne par session : places entrées cumulées − places déjà facturées ; prix = prix unitaire du lot. Abandon : rien ne change. Prorata : modification à la main de la ligne du brouillon.

### 5.6 Mode « avance – acomptes – solde »

- Le mode exige un **montant maximum** sur l'engagement (refus sinon) : les % et le plafond du solde s'y appuient.
- **Échéancier** sur l'engagement (table `commitment_installments` : libellé, date, montant en centimes **ou** pourcentage du montant maximum, ordre ; `invoice_id` une fois facturée). Somme des échéances ≤ montant maximum (refus sinon).
- Une échéance dont la date est atteinte et non facturée apparaît dans « À traiter » du responsable (`MarchesTodo`) ; « Facturer » crée une facture d'une ligne.
- **Solde** (bouton disponible après la date de fin, ou à tout moment par le responsable) : consommé réel de l'engagement (M2 `Consumption`, montant par unité de lot) plafonné au montant maximum − total des échéances facturées (avoirs déduits). Négatif → Marchés propose des avoirs en remontant les échéances facturées (un avoir ne dépasse pas le reste de la facture qu'il corrige, `InvoiceValidator`). Un lot `flat` compte son prix une fois dès qu'une place est entrée ; un lot sans prix compte 0 et est signalé.
- Les factures de dossier déjà validées pour un financement rattaché (5.2) sont déduites du solde et des quantités globales.

### 5.7 Groupement

- Rôle de CAP lu sur l'engagement (`own_role_id`, référentiel `tender_role`, `meta.role` : `lead` mandataire, `member` co-traitant, `solo` seul, `subcontractor` sous-traitant).
- **Mandataire** : la facture de CAP porte ses lignes calculées ; les lignes des co-traitants sont **ajoutées à la main** sur le brouillon (montant déclaré par le co-traitant), marquées co-traitées (`cotraitant_id` = fiche du membre). Le reversement suit `CotraitantPayouts`.
- **Co-traitant** : CAP ne facture que ses propres lignes (aucune ligne co-traitée).
- Seul, sans rôle ou sous-traitant : CAP facture ses propres lignes, sans ligne co-traitée (un sous-traitant facture en principe le mandataire, pas l'acheteur : hors M4, à confirmer sur un vrai cas).

### 5.8 Références et PDF

- Destinataire = acheteur ; société = nouvelle colonne `company_id` de l'engagement (choisie à la première facture, mémorisée).
- `buyer_reference` = n° du bon de commande si **toutes** les lignes relèvent d'une même session qui en a un, sinon n° du marché ; `service_code` = profil financeur Chorus. Mention fixe « Marché n° … – lot … – période … » sur le PDF.
- Échéance de paiement : `PaymentTerms` du profil financeur (existant).

### 5.9 Écrans

- Page de l'engagement, section **« Facturation »** : mode, factures émises (n°, date, période ou échéance, montant, état de paiement), brouillon ouvert, bouton « Facturer » adapté au mode (période ; échéance ; solde), échéancier modifiable (mode `schedule`).
- Bloc dossier : « Facturé au marché » sur la ligne du financement concerné.
- Liste des factures de Finance : filtre « Origine : marché ».

### 5.10 Droits

- Créer un brouillon depuis l'engagement : `marches.manage` sur l'engagement **et** `finance.invoices.manage` (périmètre « Tout », comme une facture libre). Valider, envoyer, régler : droits de Finance inchangés.
- Lire la section « Facturation » : `marches.view` ; montants des factures : avec un droit de lecture des factures, sinon masqués.

## 6. Garde-fous

- **Origine `commitment`** : migration qui élargit les deux CHECK d'`invoices.origin` ; chaque branche « facture libre » (`InvoiceDrafts`, `InvoiceRows`, `FreeInvoices::links/merge`, `InvoiceAccess`, anonymisation, validation) devient « pièce sans dossier ».
- **Annexe** : dans le **même PDF** que la facture, couverte par le même `pdf_sha256`.
- **Verrous** : création d'un brouillon de marché sous verrou de l'engagement (`lockForUpdate`) ; un seul brouillon ouvert par (engagement, lot, période) ou (engagement, échéance) ; à la validation, `CommitmentDueCheck` (5.1) re-contrôle que les quantités n'ont pas été réglées entre-temps (même clé).
- **Montants** des factures sur la page de l'engagement : visibles seulement avec la lecture des factures au périmètre « Tout » (`InvoiceAccess`).
- **Immuabilité** : une facture de marché validée suit les déclencheurs existants ; une correction = un avoir.
- **Journal chaîné** : `origin` et les nouvelles colonnes n'entrent dans `Integrity::canonical` que si renseignées (hash des pièces antérieures inchangé).
- **Requêtes bornées** : calcul d'une période en nombre fixe de requêtes quel que soit le nombre de sessions et de stagiaires (`tms-query-budget`).

## 7. Laissé au constructeur

Noms exacts des tables, colonnes et routes ; forme de la clé de rapprochement (ex. `lot:<id>:session:<id>:hours|places`) ; découpage des services ; forme des écrans (`DESIGN.md`) ; place de l'annexe dans `InvoicePdf`. TDD, `tms-new-table`, `tms-query-budget`, dictionnaire, guides `marches.md` et `finance.md`, CHANGELOG.

## 8. Mes arbitrages (à vérifier)

1. La part Région retirée du dossier **reste dans la répartition** (le contractant ne l'absorbe pas) — sinon le stagiaire ou l'entreprise serait facturé à la place de la Région.
2. Le calcul global est **cumulatif** (comme Finance) : retards et corrections d'heures passent sur la facture suivante.
3. Les lignes des co-traitants sont **saisies à la main** : Octopus ne connaît pas leurs heures.
4. N° Chorus du bon de commande seulement si toute la facture relève d'une même session ; sinon n° du marché.
5. Un engagement reçoit une **société de facturation** (choisie à la première facture).
6. Un lot dont l'unité ne correspond pas au mode de l'engagement est facturé selon **son unité**.
7. Heures : seuls les **mois clôturés** sont facturés (comme Finance).
8. Mode échéancier : **montant maximum obligatoire** ; lot `flat` compté une fois dès la première entrée ; lot sans prix compté 0 et signalé.
9. Solde négatif : **plusieurs avoirs** si nécessaire, en remontant les échéances.
10. Montants des factures sur l'engagement visibles seulement avec la lecture des factures « Tout ».

## 9. Décisions validées (2026-12-12, décidé en délégation par la session principale, sur instruction de l'utilisateur)

Validées telles quelles par la session de pilotage, l'utilisateur ayant délégué les décisions (« prend les decisions jusqu'a demain n'arret pas le projet ») : part Région retirée du dossier (arbitrage 1) ; n° de bon de commande dans Chorus seulement pour une facture d'une seule session, sinon n° du marché (4) ; seuls les mois d'émargement clôturés sont facturés (7) ; avoir obligatoire quand la facture du dossier est déjà validée ; en forfait par place, la place d'un abandon est due en entier, sans prorata.
