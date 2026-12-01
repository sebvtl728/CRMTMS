# « Mes apprenants » du formateur (livrets, étape 4)

Date : 2026-12-01. Suite de `2026-11-30-livrets-centre-entreprise-stage-design.md` (§ 11, étape 4).

## Pourquoi

Un formateur doit suivre les apprenants des sessions où il anime : planning, assiduité, émargement, livret. Aujourd'hui il
voit leurs livrets (Formation › Livrets, « Ses séances ») mais n'ouvre pas la page **Suivi** d'un stagiaire : elle exige
« Consulter les sessions », qui n'a pas de périmètre « Ses séances ». Il saisit l'émargement seulement depuis « Mon
planning ». Règle « zéro papier » : tout ce qu'il fait pour un apprenant doit pouvoir se faire dans l'application.

## Objectifs

- Une page **« Mes apprenants »** dans le menu du formateur (à côté de « Mon planning ») : les stagiaires des sessions où
  il anime au moins une séance non annulée.
- Une page **Suivi** de l'apprenant pour lui : planning individuel, **présences de toutes les séances en lecture**
  (choix de l'utilisateur), heures prévues et réalisées, signatures, onglet Livret.
- Il **saisit les présences de ses propres séances** depuis cette page (mêmes règles que « Mon planning » : séance passée,
  non annulée, mois non clôturé).

## Non-objectifs

- Aucun accès à la page de la session, à la liste ou au kanban des sessions, au dossier, aux prix, à la candidature.
- Pas de modification du planning individuel (dispenses, rattrapages), pas de lien de rattrapage à distance, pas de
  confirmation de rattrapage : ces actions restent au gestionnaire.
- Pas de nouveau droit à cocher : l'accès découle du fait d'animer.

## Anti-objectifs

- Le formateur ne doit jamais voir les **motifs** d'un écart de planning, les **besoins d'adaptation** ni les **notes**
  d'une inscription, ni l'**e-mail** de l'apprenant.
- Le droit « Consulter les sessions » n'est pas élargi (approche B écartée).

## Approches

- **A. Pages dédiées au formateur** *(retenue par l'utilisateur)* : `/mes-apprenants` et `/mes-apprenants/{inscription}`,
  qui réutilisent l'écran de Suivi existant en mode formateur. Ne touche pas aux écrans de session.
- B. Élargir « Consulter les sessions » à « Ses séances » : ouvre aussi la page et le kanban des sessions, il faudrait
  verrouiller chaque écran ; écartée.
- C. Une liste avec seulement des liens vers les livrets : pas d'agenda ni d'assiduité ; ne répond pas à la demande.

## Conception

**Accès.** L'utilisateur est relié à un formateur (`Trainers::forUser`) et détient `sessions.seances.view` (tout
périmètre). Une inscription lui est ouverte si sa session compte au moins une séance non annulée de ce formateur et si
l'inscription n'est ni annulée ni en liste d'attente ; sinon 404 (même page pour tout cas). Vaut aussi pour un
gestionnaire qui anime : l'entrée de menu apparaît dès qu'il est relié à un formateur.

**Liste « Mes apprenants ».** Une ligne par inscription : apprenant, session (libellé, dates), prochaine séance **à lui**
avec cet apprenant, heures réalisées / prévues, signature de la demi-journée en cours manquante (pastille), lien
**Suivi**, lien **Livret** quand le livret a une partie et que l'utilisateur a le droit livrets. Filtres : En cours
(défaut), À venir, Terminées (sessions finies depuis 90 jours au plus) ; recherche par nom. Requêtes groupées (une page =
nombre fixe de requêtes, skill `tms-query-budget`). Lisible sur tablette.

**Suivi en mode formateur.** Même composant que la page Suivi de la session, avec un retour vers « Mes apprenants » :
- planning individuel (séances de l'apprenant, ses horaires, dispenses et rattrapages **sans motif**) ;
- présences de toutes ses séances en lecture ; heures prévues et réalisées ; signatures (état seulement) ;
- bouton de saisie de présence **uniquement** sur les séances du formateur (passées, non annulées, mois ouvert), par les
  endpoints existants de saisie (`seances/{seance}/attendance`, qui revérifient) ;
- onglet **Livret** comme aujourd'hui (`BookletView`, droit livrets et son périmètre) ;
- jamais `planning_enrolment_id`, `email`, liens de rattrapage, confirmations.

**Saisie.** La saisie d'une présence par le formateur suit la règle de « Mon planning » (droit « Saisir les présences » sur
« Ses séances ») : si ce droit lui manque, la page reste en lecture.

**Historique et RGPD.** Rien de nouveau stocké. Les saisies passent par l'existant (audit inchangé).

## Contraintes

Français, formats de Paris, design system ; module Sessions uniquement (le CRM par `Crm\Public\Fiches`) ; aucun test sur
un nom de rôle ; TDD ; requêtes bornées.

## Laissé au constructeur *(choix du concepteur)*

Noms exacts des classes et routes ; forme de la pastille « signature manquante » ; tri de la liste (prochaine séance
puis nom) ; pagination (50 lignes).
