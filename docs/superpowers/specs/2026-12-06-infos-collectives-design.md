# Infos collectives (Admissions) : conception

Date : 2026-12-06. Statut : à valider par l'utilisateur.

## 1. Intention

Un responsable de DAS organise des **informations collectives** (« infocols ») : une réunion où il présente plusieurs formations de son DAS à un groupe (souvent une dizaine de personnes, parfois plus). Chaque personne présente doit repartir avec une **fiche complète** et devenir **candidate**. Aujourd'hui tout se ressaisit à la main après la réunion.

Deux façons de remplir la fiche :

- la personne la remplit **elle-même sur son téléphone**, en scannant un **QR code** affiché pendant la réunion ;
- le **responsable la remplit pour elle** depuis son poste (personne allophone, sans téléphone, à l'aise ni avec l'écrit ni avec le numérique).

Ce qui arrive du téléphone n'entre **pas directement** dans le CRM : les fiches attendent dans une liste **« à vérifier »** de l'info collective ; le responsable valide chacune (rattachement à une personne existante ou création) ou l'écarte. Le CRM et la liste des candidats restent propres.

## 2. Buts, non-buts, anti-buts

**Buts**
- Créer et suivre une info collective (date, lieu, DAS, formations présentées).
- Recueillir 10 fiches ou plus en quelques minutes, sans compte, par QR code.
- Permettre au responsable de saisir une fiche pour quelqu'un.
- Transformer chaque fiche validée en personne du CRM + **une candidature « Identifié » par formation cochée**.
- Signaler les personnes déjà connues avant toute création.

**Non-buts**
- Pas d'inscription en ligne à l'info collective avant la réunion (pas d'invitations, pas de rappels).
- Pas d'émargement signé de l'info collective (le nombre de fiches tient lieu de compte des présents).
- Pas de formulaire traduit : le français seul ; pour une personne allophone, le responsable saisit.
- Pas de dépôt de fichier sur le formulaire public.

**Anti-buts** (échec même si « ça marche »)
- Une fiche venue d'un téléphone qui entre dans le CRM ou dans les candidats sans validation.
- Un doublon créé sans que le responsable ait vu la personne semblable.
- Des données personnelles de fiches jamais validées gardées sans limite.
- Un lien public qui révèle autre chose que le titre de l'info collective et ses formations (ni nom de participant, ni autre organisme).

## 3. Contraintes (CLAUDE.md)

- Module **Admissions** ; il n'atteint le CRM que par `Crm\Public\*` et le catalogue que par `Trainings` / `TrainingUsage` ; aucun autre module n'importe ce code ni ne nomme ses tables (`ModuleBoundariesArchTest`, ajouter les tables à `ADMISSIONS_TABLES`).
- Tables métier : `tenant_id`, `BelongsToTenant`, RLS, UUID v7, suppression logique sur l'info collective. Migrations numérotées après `2027_02_11_000003`.
- Référentiels pour les listes (DAS, origine, situation, niveau) : on stocke les **id**, `ReferenceUsage::register`.
- Français partout, dates de Paris. TDD.
- Données personnelles jamais en clair dans `audit_logs` ni les journaux ; purge et anonymisation.
- Droits par périmètre, jamais par nom de rôle.

## 4. Approches

- **A. Volet « Infos collectives » dans Admissions, avec fiches en attente** (retenue) : l'info collective et ses fiches reçues vivent dans leurs propres tables ; seule la validation crée la personne (`Crm\Public\Trainees`) et les candidatures (`CandidatureWriter`). Rien n'entre dans le CRM avant le clic du responsable.
- **B. Créer tout de suite des candidatures « en attente »** : moins de code, mais des fiches non vérifiées (doublons, saisies fantaisistes) entreraient dans le CRM et la liste des candidats : contraire à la demande.
- **C. Ranger l'info collective dans les Sessions** : écarté ; une info collective n'a ni dossier, ni inscription, ni facture, ni présence signée.

L'utilisateur a choisi « à vérifier » et laissé la façon de construire à Claude : A.

## 5. Ce que voit l'utilisateur

### 5.1 Liste et création (Formation › Candidats › onglet « Infos collectives »)

Liste : date, titre, DAS, lieu, responsable, fiches **à vérifier** / validées / écartées. Filtre à venir / passées. Bouton **Nouvelle info collective** :

- **titre** (ex. « Info collective Commerce – janvier »), **date**, heure de début et de fin, **lieu** (texte) ;
- **DAS** (un seul) ;
- **formations présentées** : une ou plusieurs formations du catalogue **de ce DAS** (la liste ne montre que celles-là) ;
- **origine** donnée aux candidatures (référentiel « Origines »), proposée par défaut = celle de la dernière info collective créée dans l'organisme ;
- **responsable** (par défaut : l'auteur).

Le **DAS** se fige à la première fiche validée. Titre, lieu, date, horaires, responsable et origine restent modifiables : le lien suit la nouvelle date (il ne marche que ce jour-là) et la purge (§ 9) compte depuis la date en vigueur. Une formation ne se retire plus si une fiche reçue l'a cochée.

### 5.2 Pendant la réunion (page de l'info collective)

- **Afficher le QR code** : plein écran, QR + adresse courte en clair. Le lien ne fonctionne **que le jour de l'info collective** (jour de Paris) et tant que le responsable ne l'a pas **fermé** ; **Rouvrir** crée un nouveau lien (l'ancien meurt), le jour même seulement.
- La liste des fiches reçues se met à jour (rechargement périodique, pas de temps réel exigé).
- **Ajouter une personne** : le même formulaire, rempli par le responsable depuis l'application (possible aussi avant ou après le jour J). Il passe par la même détection de doublons et se valide dans le même geste (§ 5.4).

### 5.3 Le formulaire (téléphone, sans compte)

En-tête : nom de l'organisme (comme les autres pages publiques), titre et date de l'info collective. Champs :

| Champ | Obligatoire |
|---|---|
| Civilité | non |
| Prénom, nom | oui |
| Date de naissance | oui |
| Téléphone portable | oui |
| E-mail | oui |
| Adresse (ligne 1, ligne 2), code postal, ville | code postal et ville oui |
| Situation actuelle (référentiel « Situations professionnelles ») | oui |
| Niveau de diplôme (référentiel « Niveaux de formation ») | oui |
| Dernier diplôme obtenu (texte) | non |
| Identifiant France Travail | non |
| Formation(s) qui m'intéressent (cases, formations de l'info collective) | au moins une |
| Champs personnalisés des candidatures (actifs, hors « fichier » et hors types sensibles comme le NIR) ; un champ « requis pour l'admission » reste facultatif ici | non |
| « J'accepte que mes données soient utilisées pour étudier ma candidature » (texte seul : aucun réglage de politique de confidentialité n'existe ; un lien viendra avec ce réglage) | oui |

Après l'envoi : page « Merci, votre fiche a bien été transmise » ; **Remplir une autre fiche** (cas d'un téléphone prêté). Aucune donnée de la fiche n'est réaffichée. Lien fermé, inconnu, d'un autre jour ou d'une info collective à la corbeille : même page « Lien invalide ou expiré » (404).

Le formulaire est utilisable au téléphone (gros champs, une colonne, sélecteur de date natif), suit `DESIGN.md`.

### 5.4 Après la réunion : « à vérifier »

Pour chaque fiche reçue, une ligne : nom, date de naissance, téléphone, formations cochées, heure d'envoi, et **« Personne peut-être déjà connue »** avec les personnes semblables du CRM (mêmes règles que le formulaire Personne). Le responsable ouvre la fiche (il peut **corriger** une faute de frappe), puis :

- **Valider** en choisissant **Créer une nouvelle personne** ou **Rattacher à <personne semblable>** (ou rechercher une autre personne) ;
- **Écarter** (motif libre facultatif) : fiche fantaisiste, envoyée deux fois…

Validation (une transaction, verrou de la fiche) :
1. **Nouvelle personne** : créée comme **particulier**, avec identité, coordonnées, adresse, situation, niveau, et rattachée au DAS de l'info collective. **Personne existante** : les champs vides de sa fiche sont **complétés** ; pour chaque champ **différent** (portable, e-mail, adresse, situation, niveau…), l'écran de validation montre « CRM : … / fiche : … » avec une case **Remplacer**, décochée par défaut : seul ce qui est coché écrase la fiche. Le DAS est ajouté. (Compléter ou remplacer exige le droit de modifier la fiche, § 6.)
2. **Une candidature « Identifié » par formation cochée** : DAS, formation, origine et responsable de l'info collective, identifiant France Travail, dernier diplôme, champs personnalisés. Si la personne a déjà une candidature **ouverte** (ni non retenue, ni désistée) pour la même formation, on n'en crée pas une deuxième : la fiche est validée et la ligne le dit.
3. La fiche passe à **validée** (qui, quand, personne, candidatures créées) ; ses données saisies sont **effacées** (elles vivent désormais dans le CRM et la candidature).

Validation **groupée** : « Valider toutes les fiches sans personne semblable » (création de nouvelles personnes) ; les fiches avec une personne semblable se traitent une par une.

Une fiche validée ou écartée ne revient pas à « à vérifier ».

### 5.5 Bilan

En tête de la page : fiches reçues, validées, écartées, à vérifier, candidatures créées, par formation. Liens vers les candidatures créées. Une ligne **« À traiter »** (`TodoSources`) : « Fiches d'info collective à vérifier », comptée dans le périmètre de l'utilisateur.

## 6. Droits et périmètre

Pas de nouveau droit : on réutilise ceux des candidatures.
- **Consulter** les infos collectives : `admissions.candidatures.view`.
- **Créer, modifier, afficher le QR, ajouter, valider, écarter** : `admissions.candidatures.update`.
- **Mettre à la corbeille** : `admissions.candidatures.delete` (comme une candidature) ; restaurer : `trash.manage` (Administration › Corbeille).
- **Périmètre** (celui du droit utilisé) : `own` = responsable ou créateur de l'info collective ; `das` = `das_id` dans les DAS de l'utilisateur ; `all`. Hors périmètre de consultation : 404 (`Route::bind`).
- **Personnes semblables** : montrées comme aujourd'hui dans « Nouvelle candidature » (`DuplicateTrainee` : nom, date de naissance, entreprise), même hors du périmètre CRM de l'utilisateur, pour qu'il ne crée pas un doublon ; il peut y rattacher la fiche (c'est ce que permet déjà « Nouvelle candidature »).
- **Compléter / modifier une fiche existante** du CRM exige `crm.fiches.update` sur cette personne (`CrmVisibility::allows`), comme l'import (`RowImporter::OUT_OF_SCOPE`). Sans ce droit, la fiche est rattachée et les candidatures créées, mais la personne n'est pas modifiée ; l'écran le dit avant de valider.

## 7. Données (proposition au constructeur)

- `info_meetings` : `tenant_id`, `id`, `title`, `das_id` (réf.), `origin_id` (réf., nullable), `responsible_user_id`, `starts_at`, `ends_at`, `location`, `token_hash` (sha256), `token_encrypted` (pour réafficher le QR), `link_closed_at`, `created_by`, `updated_by`, horodatages, `deleted_at`.
- `info_meeting_trainings` : `info_meeting_id`, `training_id` (déclaré à `TrainingUsage`), unique (réunion, formation).
- `info_meeting_entries` : `info_meeting_id`, `status` `pending|validated|discarded`, `source` `public|staff`, `data` jsonb chiffré (`encrypted:array`) ou nullable (identité, coordonnées, profil, champs personnalisés, formations cochées), `consent_at`, `submitted_at`, `reviewed_by`, `reviewed_at`, `discard_reason`, `person_id` (sans FK inter-module), `candidature_ids` jsonb, `entered_by` (pour `staff`). Pas d'adresse IP ni de navigateur stockés.
- Une entrée n'est pas `Auditable` (comme les réponses aux questionnaires) ; l'info collective l'est (titre, dates, DAS, formations ; aucune donnée personnelle).

## 8. Sécurité du lien public

- Jeton de 40 caractères, seul le sha256 sert à la recherche ; routes publiques hors `auth`, préfixe `info-collective/{token}`, limiteurs **par jeton + adresse** (une salle partage une adresse IP : la limite d'envoi doit permettre une vingtaine d'envois en quelques minutes), même 404 pour tout lien invalide.
- Au plus **200 fiches** par info collective (au-delà : message « Le nombre de fiches est atteint, adressez-vous à l'animateur »).
- Validation serveur complète (types, longueurs, référentiels actifs, formations de l'info collective seulement).
- Aucune donnée d'une autre fiche, aucun nom de participant affiché.

## 9. RGPD

- Données saisies d'une fiche **effacées à la validation**.
- Fiches **à vérifier ou écartées** : effacées (ligne supprimée) **3 mois** après la date de l'info collective, par `tms:admissions:purge` (déjà quotidien, `ForEachTenant`).
- Fusion de personnes : `person_id` des fiches repointé (`FicheLinks`) ; anonymisation : rien à effacer (plus de données saisies), `person_id` gardé.
- Export RGPD d'une personne : rien de plus (ses données sont dans le CRM et les candidatures).
- Le consentement (horodatage) est gardé sur la fiche validée.

## 10. Corbeille, historique, documentation

- Info collective : suppression logique, source de la **corbeille de l'administrateur** (`AdmissionsTrash`), restauration par une seule porte ; les fiches « à vérifier » d'une info collective à la corbeille ne sont plus validables et suivent la purge normale.
- Historique des candidatures créées : l'origine suffit ; la page de l'info collective liste ses candidatures.
- `tms/docs/admissions.md` (nouvelle section), `data-dictionary.md`, section du guide par rôle (`UserGuide`, droit `admissions.candidatures.update`, périmètres existants), jeu de démonstration (`DemoData::register`, une info collective passée avec fiches validées et une à vérifier), `CHANGELOG`.

## 11. Ce qui est laissé au constructeur

- Noms exacts des classes (proposition : `Admissions/InfoMeetings/` : `InfoMeeting`, `InfoMeetingWriter`, `InfoMeetingLink`, `InfoMeetingEntries` (dépôt public et saisie), `EntryReview` (valider / écarter), `PublicInfoMeetingController`).
- Les compléments nécessaires dans `Crm\Public\Trainees` : accepter l'adresse à la création, `similar(array)` (personnes semblables sans créer), lecture des champs comparables d'une personne, `complete(personId, données, champsÀRemplacer)` (complète les vides, remplace les champs cochés, contrôle `crm.fiches.update`), ajout du DAS à une personne existante.
- Écran : composants shadcn existants, page publique sur le modèle du questionnaire public et de l'émargement (QR par `SlotQr`/bacon, SVG, aucun service externe).

## 12. Décisions prises par Claude (à vérifier par l'utilisateur)

1. Pas de champ « fichier » ni de champ sensible (NIR) sur le formulaire public : à compléter dans la candidature.
2. Un champ personnalisé « requis pour l'admission » n'est pas obligatoire sur le formulaire (il l'est toujours pour passer « Admis »).
3. Une candidature par formation cochée ; pas de seconde candidature ouverte pour la même formation.
4. Personne existante : champs vides complétés, différences montrées une à une avec « Remplacer » décoché par défaut (choix de l'utilisateur).
5. Le lien ne marche que le jour de l'info collective ; le responsable peut le fermer et le rouvrir.
6. Fiches non validées effacées 3 mois après l'info collective ; données saisies effacées dès la validation.
7. Réutilisation des droits des candidatures, sans nouveau droit (corbeille : `admissions.candidatures.delete`).
10. Personnes semblables montrées comme dans « Nouvelle candidature », même hors périmètre ; modifier une fiche existante exige le droit de modifier les fiches du CRM sur elle.
11. Case de consentement sans lien (aucun réglage de politique de confidentialité n'existe).
12. Date modifiable : le lien et la purge suivent la nouvelle date ; DAS figé à la première validation.
8. Origine des candidatures choisie sur l'info collective (référentiel « Origines »), pas de valeur codée en dur.
9. Au plus 200 fiches par info collective.
