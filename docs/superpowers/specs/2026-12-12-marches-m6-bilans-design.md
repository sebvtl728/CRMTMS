# Marchés publics M6a — Bilans d'engagement

Statut : conception **décidée en délégation** le 2026-12-12. L'utilisateur a délégué les décisions jusqu'au lendemain (« prend les decisions jusqu'a demain n'arret pas le projet »), relayé par la session de pilotage. Chaque choix fait à sa place est marqué *(délégation)* et repris au § 8 pour le débrief.

Cadrage : `2026-12-10-region-marches-publics-cadrage.md` (§ M6). Suite de M1 à M5.

## 1. Pourquoi

Un marché Région (ou un autre engagement public) se pilote avec des bilans : en comité de pilotage, à la demande du chargé de mission, et à la clôture de l'action. Aujourd'hui, la page d'un engagement montre déjà places, heures, consommation, prescripteurs et sorties (M1 à M5), mais **rien ne sort de l'application** : il faut recopier les chiffres à la main dans un tableur ou un document. M6a produit ce bilan en un clic, au format attendu d'une remise (PDF) et d'un retraitement (CSV).

L'export au format d'import de la plateforme Région (58 colonnes, FSE) est **M6b** : il attend la notice d'import et les listes de valeurs, que l'utilisateur demande à la Région ou à Formevol.

## 2. Ce qui existe (à réutiliser)

- `Places\PlaceCounts::forLots` : places achetées, entrées (`enrolled|confirmed|abandoned`), abandons, liste d'attente, restantes.
- `Consumption\Consumption::forCommitments` : places, minutes et montant consommés par lot, par bon de commande et pour l'engagement ; commandé ; sans bon.
- `Orientation\LotOrientation::forLots` : prescripteurs (orientés, entrés, sortis) et sorties par famille, à la sortie et à 6 mois.
- `Places\FundedEnrolments::forLots` : la définition unique de « stagiaire du lot » (financement rattaché, accordé ou non, refusé exclu).
- `Sessions\Public\Exits`, `Prescriptions`, `RealisedHours`, `SessionLookup` ; `Crm\Public\Fiches::personLabels`.
- Modèle d'export : `Crm\Dashboard\DashboardExportController` (CSV « ; » UTF-8 avec BOM, montants français ; PDF par `Core\Documents\PdfRenderer` ; journal d'audit à chaque export).

## 3. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Depuis la page d'un engagement, trois téléchargements :
  1. **Bilan PDF** : document daté à remettre (en-tête de l'engagement, puis un bloc par lot : places, heures, prescripteurs, sorties et résultats ; total de l'engagement).
  2. **Bilan CSV** : les mêmes chiffres, une ligne par lot et une ligne « Total », pour un tableur.
  3. **Liste des stagiaires CSV** : une ligne par stagiaire du lot (nominative), pour pointer avec la Région.
- Chiffres **identiques à la page** : mêmes services, aucune nouvelle définition de « place », « entré », « sorti ».
- Un **arrêté au** : le bilan est arrêté à la date du jour (Paris), écrite sur le document et dans le nom du fichier.

**Non-objectifs (M6a)**
- Export au format Région / FSE (M6b).
- Bilan sur une période passée (« au 30 juin ») : les états d'inscription n'ont pas d'historique ; le recalcul serait faux. *(délégation)*
- Bilan multi-engagements (tous les marchés d'une Région) : plus tard si demandé.
- Résultats de certification (réussite à l'examen) : aucune donnée aujourd'hui ; les « résultats » sont les situations à la sortie et à 6 mois (M5). *(délégation)*
- Montants facturés (M4) : restent sur la page, réservés à la lecture des factures ; le bilan ne les reprend pas. *(délégation)*

**Anti-objectifs**
- Un deuxième calcul des places ou des heures qui divergerait de la page.
- Une donnée personnelle dans un export sans droit ni trace.
- Coder une Région ou un format de bilan propre à un financeur.

## 4. Approches considérées

- **A — exports à la demande depuis les services existants (retenue)** *(délégation)*. Un service `Reports\CommitmentReport::for(commitment)` assemble les sorties de `PlaceCounts`, `Consumption`, `LotOrientation` ; un second, `Reports\TraineeRows::for(commitment)`, la liste nominative. Contrôleur `CommitmentReportController` (csv, pdf, trainees). Rien n'est stocké. Simple, toujours à jour, chiffres identiques à la page.
- **B — bilans figés et archivés** (écartée pour M6a) : chaque bilan émis serait gardé (PDF + sha256) comme une pièce. Utile pour prouver ce qu'on a remis, mais demande numérotation, liste et annulation ; à ajouter si l'usage le réclame.
- **C — tableau de bord générique avec filtres** (écartée) : réutiliser le tableau de bord CRM ; ses cartes et filtres ne portent ni lots ni marchés.

## 5. Ce qui change

**Marches**
- `Reports\CommitmentReport::for(PublicCommitment $c): array` : en-tête (acheteur, n°, objet, type, période, mode de facturation, responsable, arrêté au) ; par lot (n°, intitulé, formations ; places achetées / entrées / abandons / en attente / restantes ; heures commandées et réalisées, montant consommé selon l'unité comme sur la page ; prescripteurs ; sorties à la sortie et à 6 mois par famille, avec `none`) ; total de l'engagement (sommes ; `null` reste « — » quand un lot n'a pas la donnée). Requêtes en nombre fixe quel que soit le nombre de lots (`tms-query-budget`).
- `Reports\TraineeRows::for(PublicCommitment $c): list<array>` : une ligne par stagiaire de `FundedEnrolments` (liste d'attente comprise, état écrit en clair) : lot, session (n°, dates), formation, nom, prénom, prescripteur, n° et date de prescription, état, entrée, sortie (ou date d'abandon et motif), heures prévues et réalisées, situation à la sortie, situation à 6 mois et date des nouvelles. Tri : lot, session, nom. Nombre de requêtes fixe.
- `Http\CommitmentReportController` : `GET marches/{commitment}/bilan.pdf`, `bilan.csv`, `stagiaires.csv`.
  - Bilan PDF et CSV : droit `marches.view` dans son périmètre (le `Route::bind` donne déjà 404 hors périmètre).
  - Liste nominative : droit `marches.manage` dans son périmètre (`CommitmentController::manageable`, 403 sinon) *(délégation : donnée personnelle, même niveau que les écritures)*.
  - Chaque export est journalisé (`marches.report.exported`, format, id de l'engagement ; aucune donnée personnelle dans le journal).
- Vue Blade `documents/marches-report.blade.php`, sur le modèle du PDF des tableaux de bord (même dossier, mêmes styles), **sans logo** en M6a *(délégation : un bilan n'est pas une pièce émise ; le logo viendra avec l'archivage des bilans si on l'ajoute)*.
- Page `marches/show.tsx` : menu « Exporter » (Bilan PDF, Bilan CSV, Liste des stagiaires CSV ; la dernière seulement si l'utilisateur peut gérer l'engagement).

**Sessions** : `Sessions\Public\Exits::forEnrolments` gagne `entered_on` (date d'entrée), `left_on` (date brute de sortie ou d'abandon) et `abandon_reason` (libellé) ; même requête, aucun autre changement. *(délégation : c'est le lecteur public des sorties ; un nouveau service ferait doublon)*

Aucun autre module ne change. Pas de migration, pas de nouvelle table.

**Règles de la liste nominative** (alignées sur les totaux du bilan) *(délégation)* :
- heures prévues = `enrolment_planned_minutes` de `RealisedHours` (ce que le stagiaire doit suivre), réalisées = `realised_minutes` ;
- date de sortie écrite seulement si `exit_on` ≤ arrêté au (comme `LotOrientation`) ; un abandon montre sa date (`left_on`) et son motif ;
- situation à 6 mois et date des nouvelles écrites telles que saisies ;
- prescripteur absent = « Sans prescription » (libellé `LotOrientation::WITHOUT`) ;
- colonne « Financement accordé » (Oui/Non, `agreed` de `FundedEnrolments`).

**Règles du bilan** *(délégation)* :
- heures commandées d'un lot = `lots[].ordered.minutes` de `Consumption` (places commandées = `ordered.places`), réalisées = `lots[].total.minutes` ; total de l'engagement réalisé = `commitment` de `Consumption` ;
- un total (places achetées, commandées) est « — » dès qu'un lot n'a pas la donnée, plutôt qu'une somme partielle trompeuse ;
- formations du lot par `Catalogue\Trainings::findMany` (déjà lu par la page) ;
- journal : `AuditRecorder::record('marches.report.exported', <engagement>, [], ['format' => …])`, sujet = l'engagement ;
- en-tête du PDF : logo de l'organisme par le mécanisme des autres PDF (`CompanyBranding`), choix exact au constructeur.

## 6. Contraintes

- CSV : « ; », UTF-8 avec BOM, dates JJ/MM/AAAA, heures « 12,5 », montants « 1 234,56 ».
- Nom de fichier : `bilan-<n° engagement slugifié>-<AAAA-MM-JJ>.pdf|csv`, `stagiaires-<n°>-<AAAA-MM-JJ>.csv`.
- Jours de Paris ; aucun float pour un montant (`brick/math`, centimes).
- PDF par `PdfRenderer` seulement (Gotenberg) ; échec = erreur française, rien d'écrit.
- Français partout ; libellés des référentiels, jamais les codes.

## 7. Laissé au constructeur

Forme exacte des tableaux du PDF (`DESIGN.md`), découpage interne des deux services, colonnes exactes du CSV de bilan (une ligne par lot et une « Total », colonnes = indicateurs), place du menu « Exporter » sur la page. TDD ; tests de requêtes bornées ; guide `docs/marches.md` (§ 13), `admin.md` § 28, CHANGELOG, note `Marches/CLAUDE.md`.

## 8. Décisions prises en délégation (débrief)

1. M6 commence par les bilans ; l'export Région (M6b) attend la notice (décision relayée de l'utilisateur).
2. Bilan **à date du jour** seulement, sans période passée (pas d'historique des états).
3. « Résultats » = situations à la sortie et à 6 mois de M5 ; pas de réussite à l'examen.
4. Pas de montants facturés dans le bilan (réservés à la lecture des factures).
5. Bilans calculés à la demande, non archivés (approche A) ; archivage possible plus tard.
6. Liste nominative réservée au droit `marches.manage` dans son périmètre ; tout export journalisé.
7. La liste nominative inclut la liste d'attente (état écrit), le bilan la compte à part comme la page.
8. `Sessions\Public\Exits` est étendu (date d'entrée, date brute de sortie, motif d'abandon) plutôt qu'un nouveau service.
9. Un total est « — » dès qu'un lot n'a pas la donnée (pas de somme partielle).
10. Revue finale : l'engagement sans lot et l'abandon sans date ne peuvent pas exister (dernier lot non supprimable, contrainte `enrolments_abandon_check`) : pas de code pour ces cas.
11. Les heures du CSV sont arrondies au centième (demi vers le haut) ; un nombre (« -2 », « 1 234,56 ») n'est pas neutralisé comme une formule.
