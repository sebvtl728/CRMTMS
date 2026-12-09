# Scan d'une pièce d'identité dans « Ajouter une personne » (infos collectives)

Validé le 9 décembre 2026 (conversation).

## Intention

À l'info collective, la personne qui accueille ajoute un participant depuis le PC (fenêtre « Ajouter une personne »). Saisir l'identité est lent et source de fautes : un QR code permet de photographier la pièce avec un téléphone et de remplir la fenêtre du PC automatiquement.

## Objectifs / non-objectifs / anti-objectifs

- Objectif : civilité, prénom, nom, date de naissance remplis depuis la bande MRZ d'un passeport (TD3), d'une carte d'identité 2021+ (TD1), d'un titre de séjour (TD1/TD2) ou de l'ancienne carte d'identité française (format national 2 × 36).
- Non-objectif : portable, e-mail, adresse (absents de la bande) ; formulaire public (plus tard) ; lieu de naissance.
- Anti-objectifs : la photo est gardée ; une donnée lue est enregistrée sans vérification humaine ; un service externe ; un chargement depuis Internet.

## Approche retenue

Lecture **sur le serveur Octopus** (Tesseract, dans l'image de l'application, modèle OCR-B) ; écartés : service externe (données d'identité chez un tiers, payant), webcam du PC (`getUserMedia` refusé sans HTTPS depuis un autre poste du réseau) et lecture sur le téléphone (Tesseract.js en WebAssembly, d'abord retenue le 9 décembre, abandonnée le même jour : plus de 3 minutes par photo sur un iPhone).

## Conception

1. **PC** : bouton « Scanner une pièce d'identité » dans la fenêtre → `POST admissions/infos-collectives/{meeting}/id-scan` (droit `admissions.candidatures.update`) → jeton de 40 caractères, URL publique et QR (SVG serveur, `InfoMeetingQr`). La fenêtre interroge `GET …/id-scan/{token}` toutes les 2 s ; dès qu'une lecture arrive, elle remplit les 4 champs (sans écraser autre chose) et le scan se termine.
2. **Téléphone** : `GET piece-identite/{token}` (public, sans compte, organisme par l'hôte, limité en débit) → page « Prendre la photo » (`<input type=file accept=image/* capture=environment>`, fonctionne sans HTTPS). La photo est redressée et réduite à 2000 px (JPEG) sur le téléphone puis envoyée par `POST piece-identite/{token}` (`photo`, JPEG ou PNG, 10 Mo au plus).
   **Lecture** (`ZoneOcr`) : en mémoire (GD), niveaux de gris, moitié basse d'abord à 0°, 180°, 90°, 270° (PSM 6), puis la photo entière (PSM 3) ; `tesseract` reçoit l'image sur son entrée (jamais écrite), modèle `resources/ocr/ocrb.traineddata` (OCR-B, Apache-2.0 ; le modèle anglais lisait mal les « < »), caractères `A-Z0-9<`. Le fichier téléversé est effacé aussitôt. Moins de 2 s par photo.
3. **Serveur** : `MrzReader` (PHP, testé) reconnaît le format, corrige les confusions OCR dans les champs numériques, **exige la clé de contrôle de la date de naissance**, renvoie `{civility: 'Mme'|'M.'|null, first_name, last_name, birth_date}` (noms en casse « Prénom Nom », sans accents : la bande n'en a pas). Réponse au téléphone : les champs lus, ou « Lecture impossible, reprenez la photo » (422) avec un détail pour le support (forme des lignes vues, lettres et chiffres masqués). Seuls ces 4 champs sont gardés, en cache préfixé par le tenant, 10 minutes au plus, effacés à la lecture par le PC. Rien en base, rien dans les journaux, la photo et les lignes MRZ ne sont jamais stockées.
4. **Image** : `tesseract-ocr` installé dans l'étape `base` de `docker/app.Dockerfile` (dev et prod).

## Laissé au réalisateur

Nommage des composants, prétraitement d'image exact, textes d'aide.

## Extension : tout document, par l'IA du CRM (9 décembre 2026, validée en conversation)

Demande : scanner **n'importe quel document** portant l'identité (attestation, CV, courrier…) et remplir toute la partie identité et coordonnées de la fiche. **Seul le texte compte : l'image n'est jamais envoyée à l'IA**, ni gardée, ni montrée.

- Le serveur lit toujours la bande (`ZoneOcr`, sans IA) ; si l'organisme a un connecteur IA, il lit aussi la page entière en texte français (`tesseract-ocr-fra`, PSM 3 ; l'essai lent « photo entière » de la bande est alors sauté) puis une seconde fois par **RapidOCR** (Apache-2.0, environnement Python `/opt/ocr` de l'image, versions figées dans `resources/ocr/requirements.txt`, modèles inclus dans le paquet, rien téléchargé à l'exécution ; script `resources/ocr/read_text.py`, photo sur l'entrée). Ajouté le 9 décembre : sur un vrai permis de conduire (fond de sécurité rose, petits caractères), Tesseract ne lisait que 2 lignes illisibles, RapidOCR 13 lignes structurées. Les deux lectures vont à l'IA (« Lecture 1 », « Lecture 2 »), qui les recoupe, et `DocumentIdentity` envoie **ce texte seul** (8 000 caractères au plus) à `Connectors\Ai\Ai::structured` (purpose `admissions.id_scan`, 45 s au plus, schéma de types seulement).
- Champs : civilité, prénom, nom, date de naissance, portable, e-mail, adresse 1 et 2, code postal, ville, n° France Travail. Chaque valeur est normalisée comme une saisie (`Trainees::normalise`, noms en majuscules remis en casse « Martin ») puis contrôlée ; une valeur de forme invalide est écartée, jamais devinée.
- La bande prime sur l'IA pour civilité, nom, prénom, date de naissance (contrôlés par ses chiffres). IA en panne : la bande seule, sinon le message du connecteur. Sans connecteur IA : la bande seule (comme avant).
- 8 photos au plus par lien (chaque photo peut coûter une requête IA) ; la fenêtre du PC interroge chaque seconde et remplit tous les champs trouvés.
- Données : le texte part chez le fournisseur IA de l'organisme (mention sur la page du téléphone) ; le journal du connecteur ne garde ni le texte ni la réponse ; rien en base.
