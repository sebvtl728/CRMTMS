# Livrets de suivi : centre, entreprise, stage — conception

Date : 2026-11-30. Modules : Sessions (socle des livrets), Admissions (partie entreprise de l'alternance), Catalogue (case
« Livret de suivi »). Statut : à valider. Approche choisie par l'utilisateur : **B, un socle commun accroché à l'inscription**.

## 1. Intention

Aujourd'hui, un seul livret existe, celui d'apprentissage (`Admissions/Booklet`, spec 2026-11-24), accroché à la
**candidature** et réservé aux **alternants** : pages mensuelles « entreprise » (apprenti puis tuteur, par lien) et
« centre » (observations du formateur, visa), grille A / ECA / NA centre et entreprise, visites. Un stagiaire non
alternant n'a aucun livret, et un stagiaire inscrit par un dossier sans candidature ne peut pas en avoir.

L'organisme veut **trois livrets**, activés selon le profil de l'apprenant, sans papier :

| | Centre | Entreprise | Stage |
|---|---|---|---|
| Alternant (contrat d'alternance) | si la formation l'active | oui | non |
| Stagiaire avec périodes de stage | si la formation l'active | non | oui, une par période |
| Stagiaire sans stage | si la formation l'active | non | non |

## 2. Décisions de l'utilisateur

- **Livret centre** : activé par une case **« Livret de suivi »** sur la fiche formation du catalogue ; tous les inscrits
  de ces formations l'ont, alternants comme stagiaires.
- **Livret entreprise** : celui de l'alternance, inchangé dans son principe (pages mensuelles, apprenti puis tuteur).
- **Livret stage** : **un par période de stage** (les périodes peuvent être plusieurs), rempli **à la fin de la période** :
  le **stagiaire** décrit ses activités et signe, puis le lien du **tuteur** part tout seul (appréciation, grille côté
  stage, signature). **Envoi automatique le dernier jour de la période à 13 h 30.**
- Un alternant n'a jamais de livret stage ; un stagiaire n'a jamais de livret entreprise.
- **Approche B** : un socle commun accroché à l'**inscription** (`enrolments`), la partie centre des alternants y passe.

## 3. Approches considérées

- **A. Trois livrets séparés** sans toucher à l'existant : rapide, mais la partie centre d'un alternant existerait à deux
  endroits. Écartée.
- **B. Socle commun accroché à l'inscription (retenue)** : un livret par inscription, trois parties activées par le
  profil ; liens publics, codes, signatures, grille et rappels partagés ; la partie centre actuelle migre.
- **C. Tout par la candidature** : candidatures artificielles pour porter un livret. Écartée.

## 4. Objectifs, non-objectifs, anti-objectifs

- **Objectifs** : livret centre pour toute inscription d'une formation cochée ; livret stage par période ; profil lu
  des données (contrat, périodes), jamais coché à la main ; même écran pour le formateur ; automatismes (lien du mois
  entreprise existant, lien de fin de stage à 13 h 30, rappels) ; PDF de chaque livret ; mesures Qualiopi conservées.
- **Non-objectifs** : pas de nouveau contenu dans le livret entreprise ; pas de signature du représentant légal en ligne
  (toujours sur le PDF) ; pas de livret pour une inscription annulée ou en attente.
- **Anti-objectifs** : perdre une observation, un visa, une évaluation ou une signature déjà saisis lors de la reprise ;
  un tuteur qui voit la page centre ou les données d'un autre ; un lien qui part sans adresse valide ; deux livrets
  centre pour un même alternant.

## 5. Modèle

Socle dans `tms/app/Modules/Sessions/Booklets/` (Sessions possède les inscriptions ; Admissions s'y branche par un
registre public, il n'est jamais importé par Sessions).

- **Profil** (`BookletProfile::of(Enrolment)`) : `centre` = formation de la session cochée « Livret de suivi »
  (`Trainings`, champ `follow_up_booklet`) ; `company` = contrat d'alternance connu (`Sessions\Public\Paperwork::alternance`,
  déjà alimenté par Admissions) ; `placement` = au moins une période de stage de sa session **et** pas d'alternance.
- **Pages** : table `follow_up_pages` (RLS, `tenant_id`, `BelongsToTenant`, `Auditable`, UUID v7) :
  `enrolment_id`, `part` (`centre` | `company` | `placement`), `month` (centre, company) ou `placement_period_id`
  (placement), entrées du stagiaire, observations (formateur pour centre, tuteur pour company / placement),
  signatures stagiaire et tuteur (même colonnes que `booklet_months`), visa (centre). Unique (`enrolment_id`, `part`,
  `month`|`placement_period_id`).
- **Liens** : `follow_up_links` (même mécanique que `booklet_links` : jeton sha256, 30 jours, code HMAC 10 min / 5 essais
  / 1 par minute, un lien ouvert par page et signataire) ; signataire `trainee` | `tutor`.
- **Grille** : `follow_up_evaluations` (`enrolment_id`, `skill_key`, `side` `centre` | `company` | `placement`,
  `placement_period_id` nul sauf stage, `level` A / ECA / NA) ; la grille vient du catalogue (onglet Compétences), comme
  `BookletGrid`.
- **Visites** : `follow_up_visits` (inscription, date, points, formateur), reprises de `booklet_visits`.
- **Tuteur de stage** : `placement_period_hosts.tutor_person_id` (personne CRM, de préférence de l'entreprise
  d'accueil), saisi à côté de l'entreprise d'accueil (onglet Planning de la session).
- **Le livret entreprise** reste celui d'Admissions pour sa logique propre (contrat, tuteur du contrat, dispenses de
  modules), mais ses pages et liens passent dans le socle (`part = company`) : une seule mécanique de lien, de code et
  de signature.

## 6. Reprise de l'existant (migration de données)

Pour chaque candidature avec livret : l'inscription vivante de son dossier (`Admission::liveDossierIds` → inscription) ;
`booklet_months` → `follow_up_pages` (`place` centre → part centre, company → part company), `booklet_links` →
`follow_up_links`, `booklet_evaluations` → `follow_up_evaluations`, `booklet_visits` → `follow_up_visits`, fichiers de
signatures inchangés (mêmes chemins). Une candidature sans inscription vivante garde ses lignes dans les anciennes tables,
en lecture seule, signalée par la commande de reprise. Les anciennes tables ne sont supprimées qu'à une version suivante.
La reprise est une commande idempotente (`tms:booklets:migrate`, lancée par `ops/migrate.sh`), testée sur des données
copiées.

## 7. Écrans

- **Catalogue** : case « Livret de suivi » sur la fiche formation.
- **Session › Planning › Stages** : à côté de l'entreprise d'accueil d'un stagiaire, **Tuteur** (recherche de personne,
  création rapide comme ailleurs).
- **Formation › Livrets** (renommé depuis « Livrets d'apprentissage ») : tous les apprenants suivis avec leurs parties
  (centre / entreprise / stage) et les signatures en attente ; filtres par session, partie. Un formateur y voit les
  apprenants des sessions où il a des séances (« Ses séances »), comme aujourd'hui.
- **Livret d'un apprenant** : onglets selon le profil — **Centre** (pages mensuelles, observations, visa), **Entreprise**
  (pages mensuelles, envoi à l'apprenti / au tuteur), **Stage** (une carte par période : dates, entreprise, tuteur, état,
  « Envoyer au stagiaire »), **Grille** (colonnes selon les parties actives), **Visites**.
- **Pages publiques** : la page du lien affiche la page à remplir (entrées du stagiaire, observations et grille du
  tuteur), le code et la signature, comme aujourd'hui ; le libellé suit la partie (« Votre stage chez … du … au … »).
- **PDF** : un PDF par partie (centre, entreprise = l'actuel livret d'apprentissage, stage = une section par période).

## 8. Automatismes

- **Entreprise** : inchangé (lien du mois écoulé le 1er, rappels J+7 / J+14, réglage « Livret d'apprentissage »).
- **Stage** : nouveau réglage « Livret de stage » (désactivé par défaut, § 11 bis) — le **dernier jour de chaque période à 13 h 30**
  (Paris), lien au stagiaire si la page n'est pas signée ; lien du tuteur dès la signature du stagiaire ; rappels J+7 /
  J+14 à qui n'a pas signé. Un passage planifié à 13 h 30 (`tms:booklets:placement`, `ForEachTenant`), `AutomationSends`
  pour ne rien envoyer deux fois. Sans adresse (stagiaire ou tuteur) : rien, et une ligne « À traiter ».
- **Centre** : pas d'envoi (le formateur vise) ; « À traiter » compte les pages centre d'un mois fini depuis plus de
  30 jours non visées (règle actuelle, étendue à tous).

## 9. Droits

Droit existant `admissions.booklet.manage` remplacé par un droit du socle `sessions.booklets.manage` (à périmètre, avec
« Ses séances ») ; la migration des droits l'accorde à qui avait l'ancien. Le tuteur et le stagiaire n'ont pas de compte
(liens). Le tuteur ne voit jamais la page centre ni une autre période.

## 10. RGPD

Entrées, observations, points de visite dans `$auditPersonal` ; l'anonymisation d'une personne (via `FicheLinks`) efface
entrées, observations, signatures et liens de ses livrets et ferme ses liens ; export « livrets ».

## 11. Découpage

1. Socle + livret centre (tables, profil, écran formateur, case catalogue, PDF centre) et reprise des pages centre.
2. Livret stage (tuteur de stage, pages par période, liens stagiaire → tuteur, automatisme 13 h 30, PDF stage).
3. Bascule du livret entreprise sur le socle (pages, liens, grille, visites) et suppression du doublon dans Admissions.
4. Page « Mes apprenants » du formateur (suivi et livrets de ses apprenants) — demande du même jour.

## 11 bis. Règles tranchées après relecture *(choix du concepteur)*

1. **Ancrage** : un livret appartient au **parcours** d'une personne dans un dossier (`dossier_id`, `person_id`), pas à une
   seule inscription. Les pages **centre** et **entreprise** sont uniques par (dossier, personne, partie, mois) : un
   alternant inscrit à plusieurs sessions d'un même dossier a un seul livret, ses minutes centre viennent de toutes ses
   inscriptions vivantes de ce dossier (comme `Admission::booklet` aujourd'hui). Les pages **stage** sont uniques par
   (`placement_period_id`, `enrolment_id`). La reprise § 6 vise le dossier de la candidature.
2. **Alternants existants** : la reprise coche « Livret de suivi » sur toute formation qui a un livret d'alternance
   commencé ; une page déjà saisie (texte, visa, signature) reste **toujours visible**, même si la case est décochée.
3. **Profil qui change** : jamais d'effacement d'une page saisie. Case décochée, contrat ajouté, inscription annulée :
   les pages saisies restent en lecture seule, aucune page nouvelle n'est créée. Une période de stage dont une page est
   saisie ne se supprime plus (409 en français, comme les autres garde-fous) ; ses dates peuvent changer (la page suit).
4. **Alternance sans dossier** : le livret entreprise apparaît dès que le dossier existe (création depuis la
   candidature, déjà le parcours normal) ; avant, la carte Alternance affiche « Le livret s'ouvre à la création du
   dossier ». Régression acceptée : un contrat sans dossier n'a pas encore de suivi mensuel.
5. **Livret de stage automatique** : **désactivé par défaut** (comme le livret d'apprentissage) ; l'organisme l'active
   dans Administration › Automatismes. Aucun e-mail ne part seul à la mise en production.
6. **Périmètres** du nouveau droit `sessions.booklets.manage` : « Ses fiches » = responsable ou créateur du **dossier** ;
   « Ses DAS » = DAS de la **session** ; « Ses séances » = sessions où il a une séance ; la migration accorde le même
   périmètre que l'ancien droit.
7. **Stage sans entreprise ni tuteur** : la page de stage existe pour tout stagiaire de la période (hors alternants) ;
   sans tuteur (ou sans adresse), le lien du tuteur ne part pas et « À traiter » compte « Livrets de stage sans tuteur ».
8. **« Mes apprenants »** : hors de ce plan, conception séparée (lot 4 seulement cité).

## 12. Laissé au constructeur

Noms exacts des classes et routes ; forme du tableau de bord « Livrets » ; détails du PDF stage.
