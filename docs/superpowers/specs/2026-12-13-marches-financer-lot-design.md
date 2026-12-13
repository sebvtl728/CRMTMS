# Marchés : financer les stagiaires par le marché en un geste (2026-12-13)

Constat (démo lot 9 Restauration, Région `2026-PRF-0042` et France Travail `AFC-2026-ARA-17`) : pour qu'un stagiaire compte dans un marché, il faut rattacher la session, créer un financement par stagiaire avec l'acheteur, puis relier ces financements au lot, montants calculés à la main. Rattacher la session ne compte aucune place. Quatre améliorations, une branche.

## 1. « Financer les stagiaires par ce marché »

Sur le bloc « Marché public » d'une session rattachée à un lot (`marches.session`), action réservée à qui a `marches.manage` sur l'engagement.

- **Qui est financé** : chaque inscription `enrolled|confirmed` de la session, d'un dossier non annulé, qu'aucun financement non refusé de l'acheteur ne couvre déjà (couverture de `Billing::fundingCoverage` : inscription visée, sinon ligne, sinon dossier). Liste d'attente, annulés et abandons : jamais.
- **Cible du financement** : ligne au prix par stagiaire → un financement par inscription (cible `enrolment`) ; ligne au prix de groupe → un financement par ligne (cible `line`), seulement si aucune inscription de la ligne n'est déjà couverte.
- **Création** : financement de l'acheteur, état « Accordé », type choisi (référentiel `funding_type`), n° de convention facultatif, « paie directement l'organisme » coché ; puis lien au lot (`commitment_funding_links`). Une seule transaction : tout ou rien.
- **Droits** : `marches.manage` et son périmètre (`CommitmentController::manageable`, 403) ; chaque dossier doit être modifiable par l'utilisateur (`sessions.dossiers.update` et son périmètre, `Billing::allows`). Les dossiers hors périmètre sont laissés de côté et comptés à part dans l'aperçu (« N hors de votre périmètre »).
- **Frontière** : nouveau service public `Sessions\Public\SessionFundings` (`unfunded($sessionId, $funderId)` : cibles à financer avec leurs minutes prévues ; `create($targets, $common)` : passe par `FundingWriter::create`, sous le verrou du dossier). Marches ne nomme aucune table de Sessions.
- **Aperçu** : le bloc reçoit `funding_plan` (nombre de stagiaires, montant total ou null, unité, hors périmètre) ; la boîte de dialogue l'affiche avant validation (« 3 stagiaires seront financés pour 4 050,00 € »).
- **Route** : `POST marches/{commitment}/lots/{lotId}/sessions/{sessionId}/fund` (`funding_type_id`, `agreement_number`, `amount` pour un forfait).

## 2. Montant pré-rempli depuis le lot

`Marches\Links\SessionFunding` calcule le montant de chaque cible selon `meta.unit` de l'unité du lot, en centimes (`brick/math`) :

- `hour` → minutes prévues de l'inscription (`RealisedHours.enrolment_planned_minutes` : ses heures prévues, sinon celles de la session) × prix / 60, arrondi au centime ;
- `place` → prix du lot (par inscription couverte) ;
- `flat`, sans unité ou sans prix → montant saisi dans la boîte (obligatoire), appliqué à chaque financement.

Une cible ligne de groupe additionne ses inscriptions.

## 4. Premier lot à la création

Le formulaire de création demande le numéro et l'intitulé du premier lot (`first_lot_number`, `first_lot_title`, défauts « 1 » / « Lot unique », validés comme un lot). Ignorés pour un engagement issu d'un appel d'offres gagné (ses lots gagnés restent ses lots). La modification d'un engagement ne les montre pas (les lots se gèrent dans la page).

## 5. Prévu à côté du réalisé

`Consumption::forCommitments` ajoute à chaque lot `planned` (places = inscriptions financées entrées, minutes = Σ `enrolment_planned_minutes` des mêmes inscriptions, montant selon l'unité). Aucune requête de plus : `RealisedHours::forEnrolments` rend déjà ces minutes. La page de l'engagement affiche « Prévu » à côté de « Réalisé » dans la consommation du lot.

## Hors champ

Rattacher les financements de l'acheteur déjà existants mais non reliés (le geste « Marché / lot » du dossier le fait) ; action depuis la page de l'engagement (le bloc de session suffit au test).
