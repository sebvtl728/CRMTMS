# Test de positionnement optionnel — conception courte

Demande (utilisateur, 2026-12-01) : « les tests de positionnement ne sont pas pour tous les parcours, il faut un moyen simple, intuitif et rapide pour activer ou désactiver cette étape ». Validé : case sur la fiche formation + interrupteur par candidat.

## Intention

Aujourd'hui le test est obligatoire pour toute candidature (`CandidatureTransitions::TEST_REQUIRED`) : sans date de réception, ni Entretien ni Admis. Certaines formations ne font pas passer de test : l'étape doit pouvoir disparaître, d'un clic, sans casser une candidature déjà en cours de test.

- Non-objectifs : réglage par parcours (alternance / stagiaire) ou par organisme ; changer l'enum des étapes.
- Anti-objectif : une candidature avec un test envoyé ou reçu qui perd ses dates, copies ou son étape.

## Approches

1. **Retenue** — case « Test de positionnement » sur la fiche formation (cochée par défaut : comportement inchangé) + interrupteur sur la candidature (défaut = la formation, forçable oui/non).
2. Par parcours, réglage d'organisme : plus rapide, mais une formation en alternance qui exige un test ne pourrait plus l'exiger.
3. Interrupteur par candidat seulement : à refaire à chaque candidature, pas « rapide ».

## Conception

- **Catalogue** : `trainings.positioning_test boolean not null default true` ; `TrainingData::$positioningTest` ; `Trainings::withoutPositioningTest()` (sous-requête d'ids, comme `withFollowUpBooklet`) ; case dans le formulaire formation (fieldset « Admission »).
- **Admissions** : `candidatures.positioning_required boolean null` (null = suit la formation). `Candidatures\PositioningRequirement` : `for(Candidature): bool` = valeur forcée, sinon la formation (`Trainings::find`), sinon vrai (pas de formation choisie) ; `scope(Builder)` SQL équivalent pour les mesures. `CandidatureWriter` accepte la clé (`nullable|boolean`).
- **Transitions** : l'obligation du test ne s'applique que si le test est demandé.
- **Page** : prop `positioning_required` (effectif), `positioning_override` (brut), `training_positioning_test`. En tête de la carte « Test de positionnement », un interrupteur « Test demandé pour ce candidat » (enregistré au clic) ; éteint : « Pas de test pour ce candidat » et la carte se réduit à cette ligne, sauf si un test a déjà été envoyé ou reçu (tout reste affiché). Barre d'étapes : « Test envoyé » / « Test reçu » masqués quand le test n'est pas demandé et que l'étape actuelle n'en est pas une ; prochaine action après Identifié = « Planifier l'entretien » ; la carte Entretien s'ouvre dès la formation choisie.
- **Qualiopi (indicateur 8)** : dénominateur = candidatures dont le test est demandé (`PositioningRequirement::scope`).
- **À traiter** : inchangé (« Identifiées » reste à traiter).
- Rien n'est envoyé automatiquement aujourd'hui : rien à couper côté envois.

## Laissé au constructeur

Libellés exacts, docs (`admissions.md` § 1 et § 3, `crm.md` catalogue, dictionnaire), CHANGELOG.
