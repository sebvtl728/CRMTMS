# Suivi de l'apprenant en agenda — conception

Date : 2026-11-30. Modules : Sessions (`tms/app/Modules/Sessions/`), affichage seulement côté Admissions. Statut : à valider.
Maquettes : `.superpowers/brainstorm/30039-1796022044/content/suivi-agenda.html` (non versionné).

## 1. Intention

Le suivi individuel d'un apprenant est difficile à prendre en main (retour de l'utilisateur après la démo du 30/11) :

- **quatre portes** aux noms proches : carte « Suivi de formation » en bas de la fiche candidature, page « Suivi
  individuel » de la session, fenêtre « Planning individuel », livret dans un autre menu ; sur le dossier, « Suivi
  individuel » et « Planning individuel » sont deux boutons voisins ;
- la fenêtre « Planning individuel » est une **liste plate** (156 séances pour un alternant de S-2026-0004), une case par
  séance : dispenser trois semaines = une trentaine de clics ; « Ajouter des séances » est sous les 156 lignes, les
  dispenses encore en dessous ;
- **aucune lecture du temps** : ni rythme centre / entreprise, ni fériés, ni trous ; l'effet d'une dispense ne se voit pas.

Réponse retenue : **une page de suivi unique par inscription**, dont l'onglet principal est un **agenda** (mois / semaine,
panneau d'actions au clic) avec, pour un alternant, une **frise de toute la formation** en tête. Prêt pour le **test réel
de début décembre**.

## 2. Objectifs, non-objectifs, anti-objectifs

- **Objectifs** : voir le parcours individuel d'un coup d'œil (séances, dispenses, rattrapages, horaires propres,
  présence, jours en entreprise) ; agir depuis la séance (ses horaires, dispenser la séance / le jour / la semaine) ;
  dispenser d'un module et ajouter un rattrapage depuis l'agenda ; une seule porte vers le suivi.
- **Non-objectifs** : aucune règle métier nouvelle (calcul des heures, droits, verrous de `IndividualPlanningWriter`
  inchangés) ; pas de saisie des jours en entreprise (affichage déduit seulement) ; pas de glisser-déposer ; pas de
  vue multi-sessions (un agenda par inscription) ; pas de changement d'Outlook ni d'iCal.
- **Anti-objectifs** : une action « semaine » qui échoue tout entière à cause d'une seule séance verrouillée ; un agenda
  qui ment (séance affichée « attendue » alors que `IndividualPlanning` dit le contraire) ; un formateur qui obtient par
  cette page plus de droits qu'aujourd'hui ; une couleur hors des tokens (DESIGN.md : un seul bleu d'action, pas d'ombre).

## 3. Approches considérées

1. **Page de suivi unique avec agenda (retenue)** : la page « Suivi individuel » devient la seule porte ; agenda sur
   `PlanningBoard` ; panneau d'actions. 3 à 4 jours, aucune règle métier nouvelle.
2. **Fenêtre actuelle rendue lisible** (groupes par semaine repliables, case « toute la semaine », onglets) : ~1 jour,
   mais reste une liste et ne règle pas la dispersion. Écartée.
3. **« Parcours de l'apprenant » complet** (toutes ses sessions, glisser-déposer, documents et livret intégrés) : trop
   long et risqué avant le test. Écartée (peut venir après).

Lecture de l'agenda : l'utilisateur a choisi **vue mois / semaine avec panneau à droite**, **plus la frise en tête pour
un alternant** (maquettes A et B).

## 4. Conception

### 4.1 Une seule porte

- Page : `GET /sessions/{trainingSession}/stagiaires/{enrolment}/suivi` (`EnrolmentFollowUpController`, existante,
  droit `sessions.sessions.view`, 404 hors périmètre). Titre « Suivi de <nom> », sous-titre session, dates, statut
  alternant et employeur si connus.
- En-tête : chiffres clés (heures prévues avec la base si différente, heures réalisées, séances passées / total,
  émargements non signés) — données déjà dans `TraineeFollowUp`.
- Onglets (`?onglet=`) : **Agenda** (défaut) · **Heures et présences** (le tableau actuel de `TrainingFollowUp`) ·
  **Émargement** (le bloc actuel) · **Livret** (lien vers la page du livret, seulement si la candidature est en
  alternance et que l'utilisateur a `admissions.booklet.manage`).
- **Candidature** : la carte « Suivi de formation » devient un résumé (chiffres clés + bouton « Ouvrir le suivi »).
- **Dossier** et liste des inscrits de la session : « Suivi individuel » + « Planning individuel » → un seul bouton
  **Suivi**. La fenêtre `IndividualPlanningDialog` est retirée (son contenu passe dans l'agenda).
- Frontières : Sessions n'importe jamais Admissions. Le lien du livret passe par un registre public de Sessions
  (même mécanique que `DossierBlocks` : Admissions déclare l'onglet ou le lien dans son `boot`).

### 4.2 Onglet Agenda

- Composant `PlanningBoard` réutilisé (vue mois / semaine, fériés et fermetures déjà gérés), étendu par des props
  facultatives pour l'état individuel d'une séance ; « Planning des séances » et « Mon planning » inchangés.
- **Source unique** : `IndividualPlanningView` (déjà : séances de son planning, dispensées, ajoutées, horaires propres,
  présence saisie, mois clôturé), enrichie du **statut de présence** (présent / partiel / absent) et filtrée par période
  (`from`, `to`) pour ne pas charger 156+ séances d'un coup. Jamais une autre lecture que `IndividualPlanning`.
- Rendu par séance :
  - séance de sa session : bleu d'action (token) ;
  - **dispensée** : grisée, barrée, motif au survol / dans le panneau ; « module dispensé » si c'est le module ;
  - **rattrapage** (autre session) : contour pointillé, « Rattrapage S-… » ;
  - **ses horaires** : son heure de début, mention « ses horaires » ;
  - pastille de présence (présent / partiel / absent), rien si à venir ;
  - séance annulée : barrée comme dans le planning des séances.
- **Jours en entreprise** (alternant seulement) : affichés hachurés, jamais saisis. Déduction : jour ouvré (ni week-end,
  ni férié, ni fermeture) **sans séance dans son planning**, entre les dates du contrat (lues par
  `Paperwork::alternance()`), bornées par son entrée / sortie. Les périodes de stage de la session
  (`PlacementPeriods`) s'affichent avec leur libellé.
- Un jour dont toutes ses séances sont **dispensées** affiche ses séances grisées : il n'est **pas** compté en
  entreprise (la frise le marque « dispensé »). Un jour sans autre séance que des séances **annulées** n'est ni au
  centre ni en entreprise (case neutre). *(choix du concepteur)*
- Barre : précédent / suivant, Mois / Semaine, « Toute la formation » (affiche la frise seule) ; à droite
  « Dispenser d'un module » (bouton secondaire) et « + Ajouter un rattrapage » (bouton principal).

### 4.2 bis Ce que voit un lecteur sans droit de modifier *(choix du concepteur : on garde les règles d'aujourd'hui)*

- Agenda visible avec `sessions.sessions.view` (droit de la page) ; `IndividualPlanningView` s'ouvre en lecture
  (`can_edit` faux) pour ce lecteur, **sans aucun bouton d'action**.
- **Motif** des dispenses et des rattrapages (donnée personnelle) : seulement si l'utilisateur peut modifier
  l'inscription (`update`), comme les besoins d'adaptation ; sinon la dispense s'affiche sans motif.
- **Présence, émargement** (pastilles, panneau, chiffre « émargements non signés » de l'en-tête) : mêmes règles que
  `TraineeFollowUp` (`mayReadAttendance`) ; un formateur « Ses séances » ne les voit que sur ses séances.
- Tests de droits : lecteur sans `update` (aucune action, aucun motif), formateur « Ses séances » (présences de ses
  séances seulement).

### 4.3 Panneau d'une séance

Ouvert au clic sur une séance (à droite sur écran large, en feuille du bas sur téléphone) :

- date, horaires de la séance et ses horaires s'il en a, durée, module, salle, formateur, session (si rattrapage) ;
- présence et émargement de la séance pour lui ;
- actions (seulement si `can_edit`, séance non annulée, mois ouvert) :
  - **Ses horaires** (arrivée, départ, pause) / **Revenir aux horaires de la séance** ;
  - **Dispenser de cette séance** · **de toute la journée** · **de toute la semaine <n>** ;
  - **Annuler la dispense** de cette séance · **du jour** · **de la semaine <n>** (séances dispensées une à une ; même
    mode « ignorer les verrouillées » que la dispense, suppression groupée côté serveur) ;
  - **Retirer le rattrapage** (séance ajoutée sans présence) ;
- confirmation avec motif facultatif et **heures prévues après l'action** (calcul côté serveur : aperçu ou relecture
  après écriture, au choix du constructeur) ; le prix ne change pas (rappel).
- Séance verrouillée (présence ou signature saisie, mois clôturé) : actions grisées avec la raison en clair.

### 4.4 Dispenser un jour ou une semaine

- « La semaine <n> » = semaine ISO (lundi → dimanche) qui contient la séance, `<n>` = son numéro ISO (« semaine 49 »),
  quelle que soit la vue affichée. *(choix du concepteur)*

- Le client envoie le jour ou la semaine ; le serveur retrouve les séances **de son planning** sur cette plage (même à
  cheval sur deux mois), dispense celles qui peuvent
  l'être et **ignore** les autres (présence ou signature saisie, mois clôturé, déjà dispensée, rattrapage), puis répond
  « 8 séances dispensées, 2 ignorées (présence déjà saisie) ». Changement côté serveur : `exempt` accepte un mode
  « ignorer les séances verrouillées » (aujourd'hui une seule séance refusée fait tout échouer) ; tout ou rien reste le
  comportement des autres appels.

### 4.5 Module et rattrapage

- **Dispenser d'un module** : petite fenêtre listant les modules (heures prévues, état), boutons
  « Dispenser du module » / « Annuler la dispense » (appels existants).
- **Ajouter un rattrapage** : recherche de session (appel `planning/available` existant) ; une fois la session choisie,
  ses séances disponibles s'affichent **dans l'agenda**, en pointillé, cochables (chevauchement signalé) ; motif
  facultatif ; « Ajouter n séances ». Annuler revient à l'agenda normal.

### 4.6 Frise de toute la formation (alternant)

- En tête de l'onglet Agenda, repliable : une ligne par mois de l'entrée à la sortie, un carré par jour (au centre,
  dispensé, rattrapage, entreprise, week-end / férié). Un clic sur un mois ouvre la vue mois.
- Données : agrégat par jour calculé côté serveur à partir de la même source (`IndividualPlanning`), sans charger les
  séances une à une dans le navigateur.

## 5. Découpage (test de début décembre)

1. **Livraison 1 (pour le test)** : onglet Agenda (vue mois / semaine, rendu des états, jours en entreprise), panneau
   d'une séance, dispense jour / semaine avec séances ignorées, module et rattrapage depuis l'agenda, en-tête chiffré ;
   la fenêtre « Planning individuel » est remplacée par un lien vers l'onglet Agenda.
2. **Livraison 2** : frise de toute la formation ; regroupement des portes (résumé sur la candidature, un seul bouton
   « Suivi » sur le dossier et la liste des inscrits) ; onglets Heures et présences / Émargement / Livret.

## 6. Tests

- Pest : vue de l'agenda filtrée par période et statut de présence (requêtes bornées, `tms-query-budget`) ; dispense
  « ignorer les verrouillées » (comptes renvoyés, rien d'écrit sur une séance verrouillée, tout ou rien sinon) ; jours en
  entreprise seulement pour un alternant et dans les dates du contrat ; formateur sans droit de modifier : aucune action.
- Playwright : dispenser une semaine depuis l'agenda, voir les heures prévues changer ; ajouter un rattrapage.
- Documentation : `tms/docs/sessions.md` § 3 « Planning individuel » réécrit autour de l'agenda.

## 7. Laissé au constructeur

- Aperçu des heures avant confirmation ou relecture après écriture.
- Forme exacte des props ajoutées à `PlanningBoard` (ou composant voisin s'il devient trop chargé).
- Rendu téléphone (jours empilés comme le planning des séances).
