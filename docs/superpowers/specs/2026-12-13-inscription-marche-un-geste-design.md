# Inscrire un stagiaire dans un marché public en un geste (2026-12-13)

Suite de la 0.15.79 (« Financer les stagiaires par ce marché », « Inscrire des particuliers »). Pour un stagiaire France Travail ou Région, il fallait deux gestes, et le bouton Financer disparaissait une fois tout financé : l'état du financement n'était lisible nulle part. Trois points, une branche.

## 1. Bloc « Marché public » toujours lisible

`SessionCommitmentBlock` rend `linked.funding_state = {held, funded}` : `held` = inscriptions de la session qui tiennent une place (`SessionLookup::heldEnrolments`), `funded` = celles qu'un financement relié au lot couvre. Source unique : `PlaceCounts::inSessions($lotIds)` (`[lot][session] => {held, funded}`), dont `unfundedInSessions` dérive désormais (mêmes requêtes).

Affichage : « 2/2 stagiaires financés par le marché ✓ » (tout financé), « 1/3 stagiaires financés par le marché » avec l'icône d'alerte, « Aucun stagiaire inscrit » sans inscrit. Le bouton « Financer les stagiaires par ce marché » ne paraît que s'il en reste à financer (`funding_plan.trainees > 0`, inchangé). La ligne « N hors de votre périmètre » reste.

## 2. « Inscrire des particuliers » financé par le marché d'office

Registre `Sessions\Public\FundingProposals` (même principe que `SessionBlocks`, `InvoicedElsewhere`) : un module déclare dans son `boot()`

- `propose(string $sessionId, int $plannedMinutes, User $viewer): ?array{label, funder_organisation_id, funder_label, amount_cents: ?int}` : ce qu'il propose pour un nouveau stagiaire de la session (null : rien) ;
- `attach(string $sessionId, list<string> $fundingIds, User $by): void` : relie les financements créés, dans la transaction de l'appelant ; refuse par une `ValidationException`.

Marches déclare `marches` (`Links\LotFundingProposal`) : session rattachée à un lot, engagement que le viewer peut gérer (`marches.manage` et son périmètre, comme `funding_plan`). Financeur = acheteur ; montant = règle de `funding_plan` (`SessionFunding::amountCents`) : à l'heure, heures prévues de la session × prix ; à la place, prix ; au forfait ou sans prix, null (saisie). `attach` relie chaque financement au lot par `FundingLinks::attach` (acheteur, jamais refusé, un lot par financement).

`IndividualDossiers::options($session, $viewer)` ajoute `proposal` (`name`, `label`, financeur, `unit_price` en français ou null) ; le financeur est ajouté à la liste s'il n'y est pas. La fenêtre, sur une proposition : case « Financé par le marché … » cochée, financeur = acheteur, état « Accordé », prix par stagiaire = montant du lot (le financement couvre le dossier à ce prix, solde nul). Tout reste modifiable ; décocher rend le financeur « Aucun » et le prix de la formation ; changer de financeur décoche.

`create()` accepte `funding.proposal` (nom) : la proposition doit exister pour la session et l'utilisateur, et le financeur être le sien (sinon erreur `funding.proposal`) ; les financements créés sont passés à `FundingProposals::attach` dans la même transaction (tout ou rien). Sans lot (aucune proposition), rien ne change. Sessions n'importe rien de Marches.

## 3. Un seul bouton « Inscrire »

À l'étape Stagiaires, « Inscrire » remplace « Inscrire des stagiaires » et « Inscrire des particuliers ». Avec les deux droits, il demande : « Dans un dossier existant (entreprise) » ou « Des particuliers (un dossier chacun) », puis ouvre la fenêtre correspondante. Avec un seul droit, il ouvre directement la seule fenêtre permise (le choix sans droit n'est jamais proposé). Droits inchangés (`enrol`, `individuals` des props).

## Hors champ

Type de financement proposé par le marché (le référentiel reste choisi) ; n° de convention dans « Inscrire des particuliers ».
