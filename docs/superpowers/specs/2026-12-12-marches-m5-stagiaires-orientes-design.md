# Marchés M5 : stagiaires orientés — conception

Date : 2026-12-12. Statut : **conception proposée le 2026-12-12** (relue par un constructeur ; réponses de l'utilisateur intégrées ; en attente de validation).

Cadrage : `2026-12-10-region-marches-publics-cadrage.md` (§ 6 « M5 »). Incréments précédents : M1 `2026-12-10-marches-m1-socle-design.md`, M2 `2026-12-10-marches-m2-bons-de-commande-design.md`, M3 `2026-12-11-marches-m3-appels-d-offres-design.md`, M4 `2026-12-11-marches-m4-facturation-design.md`.

## 1. Intention

Les stagiaires des marchés de la Région sont **orientés** par un prescripteur (France Travail, Mission locale, Cap emploi…). La Région et le FSE demandent qui a orienté chaque stagiaire (prescripteur, n° et date de prescription), une attestation d'entrée, et ce que devient le stagiaire : sa situation à la sortie, puis six mois après. M5 recueille ces données là où elles naissent (candidature, inscription), les montre sur le marché et prépare l'export M6.

**Succès** : sur un lot, le responsable voit combien de stagiaires chaque prescripteur a orientés, combien sont entrés et sortis ; il émet l'attestation d'entrée en un clic ; à la sortie il saisit la situation ; six mois après, « À traiter » lui rappelle de prendre des nouvelles, et il note la situation à 6 mois.

## 2. Décisions de l'utilisateur (2026-12-12)

| Question | Réponse |
|---|---|
| Places réservées par prescripteur | **Pas de quota** : un décompte calculé par prescripteur (orientés, entrés, sortis) sur le lot. Un quota s'ajoutera sur le lot si un marché l'exige (non-but de M5). |
| Suivi des sorties | **Situation à la sortie + situation à 6 mois** : même référentiel ; à 6 mois, date de prise de nouvelles ; « À traiter » quand 6 mois sont passés sans réponse. Pas de questionnaire ni de relance automatique par e-mail. |
| Où saisir la prescription | **Sur la candidature seulement** (prescripteur déjà là ; ajout du n° et de la date). Le dossier et le marché la lisent. Un dossier sans candidature n'est pas « orienté ». |
| Sortie normale avant la fin de la session | **Sortie datée** : une date de sortie se saisit aussi hors abandon (entrées-sorties permanentes, sessions longues). |
| Attestations | **Attestation d'entrée** : nouveau document par stagiaire (module Documents). L'attestation de fin existante reçoit la situation à la sortie en variable. |

## 3. Approches considérées

- **A — données à leur source, lecture par Marches (retenue)**. Prescription sur la candidature (Admissions), situations sur l'inscription (Sessions), attestation dans Documents ; Marches n'ajoute qu'une lecture (décompte) et un « À traiter ». Rien n'est dupliqué ; les données servent aussi hors marché (Qualiopi, bilans).
- **B — table `marches_trainees` dans Marches** (écartée) : un enregistrement par stagiaire orienté du marché, avec prescription et situations. Isolé, mais double saisie avec la candidature (anti-but du cadrage) et rien pour les stagiaires hors marché.
- **C — champs personnalisés de candidature** (écartée) : zéro code, mais ni référentiel, ni décompte, ni « À traiter », ni export fiable.

## 4. Conception

### 4.1 Prescription (Admissions)

- `candidatures` : `prescription_number` (texte court, nullable) et `prescribed_on` (date, nullable), à côté de `prescriber_organisation_id` existant. Saisis dans la carte de la candidature où se trouve le prescripteur ; même droits et même `CandidatureWriter` (clés présentes seulement). Le n° de prescription n'est pas une donnée personnelle sensible, mais il identifie un parcours : il va dans `$auditPersonal` et l'anonymisation de la candidature l'efface.
- Validation : date de prescription non future (jour de Paris) ; n° ≤ 50 caractères ; n° ou date sans prescripteur refusés (« Choisissez d'abord le prescripteur. »).
- Le dossier montre la prescription en lecture (bloc de candidature existant du dossier, s'il y en a un ; sinon rien).
- **Lecture par registre** (aucun module n'importe Admissions, `ModuleBoundariesArchTest`) : registre nouveau `Sessions\Public\Prescriptions` (même modèle que `Paperwork::registerAlternance`), alimenté par Admissions dans son `boot()`. `Prescriptions::forEnrolments(array $enrolmentIds): array` → par inscription `{prescriber_id, prescriber_label, number, prescribed_on}` ; vide si aucun fournisseur. Marches et Documents lisent ce registre.
- **Portée** : la prescription vaut pour l'**inscription de la personne de la candidature** dans le dossier lié (une candidature = une personne), pas pour les autres stagiaires du dossier.

### 4.2 Situations de sortie (Sessions)

- Référentiel nouveau `exit_situation` (par organisme), livré avec : Emploi, Formation, Recherche d'emploi, Autre. `meta.family` ∈ `employment|training|seeking|other` pour l'export M6 et les bilans (le comportement lit `meta`, jamais le libellé ni le code).
- `enrolments` : `exit_situation_id` (FK `reference_items`, nullable), `followup_situation_id` (FK, nullable), `followup_on` (date, nullable). `ReferenceUsage::register` pour les deux colonnes.
- **Saisie de la situation à la sortie** : sur l'inscription, quand elle est sortie (abandon : avec le motif et la date déjà demandés ; fin normale : dès que la session ou le parcours individuel est terminé). Facultative (la Région ne concerne qu'une partie des stagiaires). Refusée tant que l'inscription n'est pas sortie (« La situation de sortie se saisit à la sortie du stagiaire. »).
- **Sortie normale datée** : `Enrolments::leave(Enrolment, CarbonImmutable $leftOn)` pose `left_on` sur une inscription `enrolled|confirmed` sans changer son état (l'abandon reste `abandon()`, avec motif). Date ≥ date d'entrée effective, ≤ aujourd'hui (Paris), ≤ fin de la session ; effaçable (« Annuler la sortie ») tant que la situation à 6 mois n'est pas saisie. Bouton « Sortie » à côté de « Abandon » sur la ligne d'inscription. `left_on` a déjà le même sens partout (présences, heures réalisées, planning individuel, `{date_sortie}`) : aucune séance après la sortie. Le constructeur vérifie chaque lecteur de `left_on` (notamment `Sessions\Public\Billing`) pour qu'une sortie normale ne soit jamais traitée comme un abandon (dédit, motif).
- **Date de sortie de référence** = `left_on`, sinon dernier jour de la session ou du parcours (déjà calculé pour l'attestation de fin : `{date_sortie}`). Une seule fonction publique la donne : `Sessions\Public\Exits::forEnrolments(array $ids)` → `{exit_on, exit_situation, followup_situation, followup_on}`.
- **Situation à 6 mois** : `followup_situation_id` + `followup_on` (date de prise de nouvelles, ≥ date de sortie, non future). Saisissable dès la sortie (un stagiaire peut donner des nouvelles plus tôt) ; l'échéance « 6 mois » sert seulement au rappel.
- Une situation (sortie ou 6 mois) se modifie et s'efface librement (pas de verrou), journalisée (audit).

### 4.3 Attestation d'entrée (Documents)

- `DocumentType::EntryCertificate` (« Attestation d'entrée en formation »), document **par stagiaire** comme l'attestation de fin, mêmes droits, numérotation, archivage, envoi et signature éventuelle.
- Émise dès que la **date d'entrée effective** (`entered_on`, sinon début de la session, comme `{date_entree}`) est atteinte (jour de Paris) et que l'inscription compte une place (`enrolled|confirmed|abandoned`) ; sinon 409 « L'attestation d'entrée s'émet une fois le stagiaire entré. ».
- `DocumentType` : `perEnrolment` vrai, `afterTraining` faux, non signable, **logos partenaires affichés** (`showsPartnerLogos`, pièce remise au stagiaire d'un marché Région/FSE).
- Textes par défaut (modifiables comme les autres, `DocumentTexts`) : « {societe} atteste que {stagiaire} est entré(e) en formation « {formation} » le {date_entree}. » et, si une prescription existe, un bloc « Prescription » : « Orienté(e) par {prescripteur}, prescription n° {numero_prescription} du {date_prescription}. » (bloc omis sans prescripteur).
- Nouvelles variables `{prescripteur}`, `{numero_prescription}`, `{date_prescription}` (lues par `Prescriptions::forDossiers`) et `{situation_sortie}` (attestation de fin, vide si non saisie). Documents lit Admissions seulement par ce service public.

### 4.4 Marchés : décompte par prescripteur et rappel

- **Bloc du lot** (page engagement, carte du lot) : tableau « Prescripteurs » — une ligne par prescripteur (+ « Sans prescription ») avec **orientés** (stagiaires financés du lot, définition `Places\FundedEnrolments`, dont le dossier a une prescription de ce prescripteur), **entrés** (états qui comptent une place), **sortis** (date de sortie de référence passée). Requêtes en nombre fixe quel que soit le nombre de lots (`tms-query-budget`).
- **Résumé des sorties du lot** : nombre de sorties par famille de situation (`meta.family`) et « non renseignée », à la sortie et à 6 mois. Pas d'écran de saisie dans Marches : chaque ligne renvoie à l'inscription.
- **À traiter** `marches.followups` (groupe « Marchés », responsable de l'engagement seulement, comme `marches.installments`) : stagiaires financés d'un lot dont la date de sortie de référence + 6 mois est passée et sans `followup_situation_id`, depuis au plus 12 mois (au-delà, on ne rappelle plus). Le lien mène à une page légère de Marches « Suivis à 6 mois » (une ligne par inscription : stagiaire, engagement, lot, date de sortie, lien vers l'inscription), filtrée sur les engagements dont l'utilisateur est responsable.

## 5. Buts, non-buts, anti-buts

**Buts** : prescription complète sur la candidature ; attestation d'entrée ; situations à la sortie et à 6 mois ; décompte par prescripteur et résumé des sorties sur le lot ; rappel à 6 mois.

**Non-buts** : quota de places par prescripteur ; saisie de la prescription sur un dossier sans candidature ; questionnaire ou e-mail automatique de suivi à 6 mois ; export Région/FSE (M6) ; envoi de l'attestation au prescripteur.

**Anti-buts** : dupliquer la prescription ou la situation dans Marches ; coder en dur une liste de situations ou un prescripteur ; faire lire à Marches ou Documents les tables d'Admissions ou de Sessions.

## 6. Laissé au constructeur

Noms exacts des routes et composants, forme des écrans (design system `DESIGN.md`), placement exact des champs dans les cartes existantes, découpage interne des services. Règles du dépôt : TDD, `tms-new-table` (colonnes, référentiel, `ReferenceUsage`, dictionnaire de données), `tms-query-budget`, guide utilisateur (`docs/marches.md`, `docs/admissions` le cas échéant, `docs/sessions.md`), CHANGELOG, migrations numérotées après la dernière existante.

## 7. Points ouverts

- Aucun.

## 8. Choix du concepteur après relecture (2026-12-12)

- Registre `Sessions\Public\Prescriptions` plutôt qu'un `Admissions\Public` (règle du dépôt et test d'architecture inchangés).
- Prescription rattachée à l'inscription de la personne de la candidature.
- Attestation d'entrée sur la date d'entrée effective (`entered_on` vide = début de session) ; logos partenaires affichés.
- « À traiter » `marches.followups` → page « Suivis à 6 mois » (une ligne par inscription).
