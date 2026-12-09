# Scan d'une pièce d'identité dans « Ajouter une personne » (infos collectives)

Validé le 9 décembre 2026 (conversation).

## Intention

À l'info collective, la personne qui accueille ajoute un participant depuis le PC (fenêtre « Ajouter une personne »). Saisir l'identité est lent et source de fautes : un QR code permet de photographier la pièce avec un téléphone et de remplir la fenêtre du PC automatiquement.

## Objectifs / non-objectifs / anti-objectifs

- Objectif : civilité, prénom, nom, date de naissance remplis depuis la bande MRZ d'un passeport (TD3), d'une carte d'identité 2021+ (TD1), d'un titre de séjour (TD1/TD2) ou de l'ancienne carte d'identité française (format national 2 × 36).
- Non-objectif : portable, e-mail, adresse (absents de la bande) ; formulaire public (plus tard) ; lieu de naissance.
- Anti-objectifs : la photo quitte le téléphone ; une donnée lue est enregistrée sans vérification humaine ; un service externe ; un chargement depuis Internet.

## Approche retenue

Lecture **sur le téléphone** (Tesseract.js, Apache-2.0, servi par Octopus) ; écartés : service externe (données d'identité chez un tiers, payant) et webcam du PC (`getUserMedia` refusé sans HTTPS depuis un autre poste du réseau).

## Conception

1. **PC** : bouton « Scanner une pièce d'identité » dans la fenêtre → `POST admissions/infos-collectives/{meeting}/id-scan` (droit `admissions.candidatures.update`) → jeton de 40 caractères, URL publique et QR (SVG serveur, `InfoMeetingQr`). La fenêtre interroge `GET …/id-scan/{token}` toutes les 2 s ; dès qu'une lecture arrive, elle remplit les 4 champs (sans écraser autre chose) et le scan se termine.
2. **Téléphone** : `GET piece-identite/{token}` (public, sans compte, organisme par l'hôte, limité en débit) → page « Prendre la photo » (`<input type=file accept=image/* capture=environment>`, fonctionne sans HTTPS). Lecture locale : image redimensionnée, niveaux de gris, OCR restreint à `A-Z0-9<`, essais à 0°, 90°, 270° ; les lignes candidates (28 à 46 caractères) sont envoyées par `POST piece-identite/{token}`.
3. **Serveur** : `MrzReader` (PHP, testé) reconnaît le format, corrige les confusions OCR dans les champs numériques, **exige la clé de contrôle de la date de naissance**, renvoie `{civility: 'Mme'|'M.'|null, first_name, last_name, birth_date}` (noms en casse « Prénom Nom », sans accents : la bande n'en a pas). Réponse au téléphone : les champs lus, ou « Lecture impossible, reprenez la photo » (422). Seuls ces 4 champs sont gardés, en cache préfixé par le tenant, 10 minutes au plus, effacés à la lecture par le PC. Rien en base, rien dans les journaux, la photo et les lignes MRZ ne sont jamais stockées.
4. **CSP** : la seule page téléphone ajoute `'wasm-unsafe-eval'` à `script-src` (WebAssembly de Tesseract), par un marqueur de réponse lu dans `SecurityHeaders`.
5. **Fichiers OCR** : `worker.min.js`, cœur `tesseract-core*-lstm.wasm.js`, le modèle OCR-B `resources/ocr/ocrb.traineddata.gz` (Apache-2.0, entraîné sur la police de la bande ; le modèle anglais lisait mal les « < ») copiés dans `public/build/ocr/` par un petit greffon Vite à la construction.

## Laissé au réalisateur

Nommage des composants, prétraitement d'image exact, textes d'aide.
