# Rôles et droits : modules, activation en masse et droits plus fins — conception

Date : 2026-12-18. Statut : à valider.

## 1. Intention

L'écran **Administration › Rôles et droits** est difficile à lire et trop grossier :

- une grille de 68 droits en lignes × 8 rôles en colonnes, rangés en 26 petits groupes, avec un menu de périmètre dans
  presque chaque case ; graisse 500 et en-têtes hors DESIGN.md ;
- certains droits couvrent beaucoup trop : « Créer et modifier les candidatures » ouvre 44 actions (fiche, tests,
  alternance, dossier, toute l'info collective, scan de pièce d'identité), « Gérer les paramètres » ouvre 12 écrans.

Cas concrets de l'utilisateur :

- un **assistant** doit inscrire à l'info collective **sans** scanner les pièces d'identité ;
- les **résultats des questionnaires** doivent se régler par périmètre (tout l'organisme, son DAS, ses fiches) ;
- l'**info collective** doit être un droit à part de « Consulter les candidatures » ;
- qui voit la **RQTH** et les **besoins d'adaptation** de la fiche candidat doit se régler séparément.

D'autres découpes viendront « à l'usage » : la structure doit rendre l'ajout d'un droit fin facile.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**

1. Page conforme à DESIGN.md.
2. Droits rangés en **5 modules** : CRM, Formations, Finances, Qualité, Admin (les mêmes que les sections de la barre
   latérale).
3. Par rôle, un **interrupteur par module** (activation en masse) **et** les cases fines dessous.
4. Les découpes de droits du § 5.

**Non-objectifs**

- Pas de droit par utilisateur (toujours par rôle) ; pas de nouveau périmètre hors own / das / all (+ « Ses séances »
  existant).
- Pas d'activation d'un module pour tout l'organisme (licence) : l'interrupteur agit sur un rôle.
- Pas d'autres découpes que celles du § 5 dans ce chantier.

**Anti-objectifs**

- **Aucune perte d'accès à la mise à jour** : un rôle qui avait un droit large reçoit tous les droits qui en sortent,
  avec le même périmètre. Un utilisateur ne doit rien remarquer avant qu'un administrateur affine.
- Jamais un test sur un nom de rôle (règle du projet) ; tout passe par un droit.

## 3. Contraintes

- Catalogue : `Core\Access\Permissions` (droits Core `CORE_LABELS`) + `Permissions::registerModule(...)` par module
  (libellé, explication, groupe, `scoped`, `defaultScopes`, `extraScopes`). Core n'importe aucun module.
- Nouveaux droits sur les rôles existants : migration sur le modèle de
  `2027_02_04_000003_grant_follow_up_booklets_right.php` (accorde le nouveau droit à chaque rôle qui a l'ancien, recopie le
  périmètre dans `role_permission_scopes`, inscrit le droit comme offert dans `role_permission_defaults_applied` pour que
  `PermissionSync` ne le réaccorde jamais après un retrait). Défauts des rôles système mis à jour dans les
  `Permissions.php` des modules (nouveaux organismes).
- Verrous existants gardés : `Permissions::LOCKED` (utilisateurs, rôles, connecteurs), `WARNINGS`, `TWO_FACTOR_ADVISED`,
  refus de retirer à soi-même le droit de gérer les rôles.
- Barre latérale (`app-sidebar.tsx`) : chaque entrée suit un droit ; les entrées gardées par `settings.manage` passent
  sur leur nouveau droit.
- Français, DESIGN.md (pas de graisse 500, pas de majuscules espacées, sélection en texte bleu, tokens).

## 4. Approches

| | Approche | Pour | Contre |
|---|---|---|---|
| A | Garder la grille droits × rôles, rangée en 5 blocs repliables avec un interrupteur par rôle | Comparer tous les rôles d'un coup | ~80 lignes × 8 colonnes, menus de périmètre partout : reste dense, pas de place pour l'explication |
| **B (retenue)** | **Un rôle à la fois** : liste des rôles à gauche, 5 modules à droite (interrupteur, compteur, droits fins dépliables avec périmètre et explication) | Lisible, place pour le réglage fin et l'explication, même schéma que la page Référentiels | Pas de vue côte à côte des rôles (compensé par les compteurs) |
| C | Une page par module | — | 5 écrans pour régler un rôle ; écartée |

L'utilisateur a choisi **B**.

## 5. Droits découpés (décidé avec l'utilisateur)

Nommage indicatif ; libellés et explications en français dans le catalogue.

**Candidats (module Formations)** — `admissions.candidatures.update` ne couvre plus que la fiche candidature
(création, modification, étapes, fichiers, alternance, dispenses, création du dossier).

| Nouveau droit | Couvre | Périmètre | Reçu par |
|---|---|---|---|
| `admissions.info_meetings.view` — Consulter les infos collectives | liste, fiche, tableau de bord, inscrits, fiches reçues | oui | qui a `candidatures.view` |
| `admissions.info_meetings.manage` — Organiser les infos collectives et inscrire | créer, modifier, inscrire, déplacer, convocations, invitations, relances, lien public | oui | qui a `candidatures.update` |
| `admissions.info_meetings.validate` — Valider les fiches reçues | valider, corriger, écarter les fiches, « Valider tout » | oui | qui a `candidatures.update` |
| `admissions.id_scan` — Scanner les pièces d'identité | QR code du scan et lecture de la photo | non | qui a `candidatures.update` |
| `admissions.positioning.manage` — Envoyer et corriger les tests de positionnement | envoi du lien, envoi du test à tous, notes | oui | qui a `candidatures.update` |
| `admissions.rqth.view` — Voir et saisir la RQTH | champ RQTH (fiche, export Région, fiche info collective) | non | qui a `admissions.sensitive.view` |
| `admissions.adaptation.view` — Voir et saisir les besoins d'adaptation | champ besoins d'adaptation | non | qui a `admissions.sensitive.view` |
| `admissions.interview_report.view` — Voir le compte rendu d'entretien | compte rendu et son PDF | non | qui a `admissions.sensitive.view` |

`admissions.sensitive.view` reste pour le **NIR** (numéro de sécurité sociale, fiche Région et « Votre situation ») ; son
libellé devient « Voir le numéro de sécurité sociale (NIR) ».

**Questionnaires (module Qualité)** — `questionnaires.view` devient **à périmètre** : tout l'organisme, son DAS (sessions
des formations de ses DAS), ses fiches (sessions dont la personne est formateur ou responsable). Rôles existants : `all`.

**Paramètres (module Admin et modules)** — `settings.manage` est retiré au profit de :

| Nouveau droit | Écrans | Module |
|---|---|---|
| `settings.security` | Sécurité | Admin |
| `settings.mail_templates` | Modèles d'e-mails | Admin |
| `settings.document_texts` | Modèles de documents (textes) | Admin |
| `settings.automation` | Automatismes | Admin |
| `settings.custom_fields` | Champs personnalisés | Admin |
| `settings.gdpr` | Durée de conservation RGPD | Admin |
| `settings.sandbox` | Bac à sable | Admin |
| `crm.settings` | Réglages du CRM | CRM |
| `sessions.settings` | Règle d'abandon et suivi, Livret d'apprentissage | Formations |
| `finance.settings` | Réglages de facturation | Finances |
| `marches.settings` | Réglages des marchés | Finances |

Chacun est accordé à tout rôle qui avait `settings.manage`. `TWO_FACTOR_ADVISED` et `WARNINGS` reprennent ceux de
sécurité, RGPD et bac à sable. Le code qui appelle `settings.manage` ailleurs (Guide, Finance, Admissions) passe sur le
droit qui correspond.

## 6. Modules (rangement de l'écran)

| Module | Groupes (sous-titres) |
|---|---|
| CRM | Entreprises et personnes, Opportunités, Devis, Actions et agenda, Chiffre d'affaires, Tableaux de bord, Imports/exports/RGPD, Réglages du CRM |
| Formations | Catalogue, Candidats, Infos collectives, Données sensibles des candidats, Sessions et inscriptions, Dossiers, Planning et présences, Formateurs et salles, Livrets, Documents, Réglages des formations |
| Finances | Factures, Règlements et financeurs, Marchés publics, Réglages de facturation et des marchés |
| Qualité | Qualiopi, Questionnaires |
| Admin | Utilisateurs et rôles, Sociétés, Référentiels, Connecteurs, Paramètres, Journal, Exports système, Corbeille, Sauvegardes |

Chaque module déclare son module d'écran (nouvel argument de `registerModule`, ou une table de correspondance groupe →
module dans Core ; au constructeur de choisir, sans que Core n'importe un module).

## 7. L'écran

```
┌ Rôles ──────────────┐  ┌ Assistant                       [Renommer] [⋯] ┐
│ Administrateur      │  │ [■] CRM                   6 droits sur 24    ▾ │
│ Direction           │  │ [■] Formations           11 droits sur 31    ▴ │
│ Responsable DAS     │  │   Candidats                                   │
│ Commercial          │  │   [✓] Consulter les candidatures [Son DAS ▾]  │
│ Assistant        ◀  │  │       Voir la liste et les fiches candidats.  │
│ Formateur           │  │   [ ] Scanner les pièces d'identité           │
│ + Nouveau rôle      │  │ [ ] Finances                               ▾ │
└─────────────────────┘  │ [■] Qualité                1 droit sur 3     ▾ │
                         │ [ ] Admin                                  ▾ │
                         └───────────────────────────────────────────────┘
```

- **Liste des rôles** (gauche) : rôle choisi en texte bleu graisse 600 sur `bg-muted` ; sous chaque nom, en petit, les
  modules actifs. « Nouveau rôle » (copie d'un rôle ou aucun droit, 2FA exigée) comme aujourd'hui. Rôle choisi dans
  l'adresse (`?role=<id>`), gardé après chaque enregistrement.
- **Module** : interrupteur, nom, compteur « n droits sur m », chevron. Un seul module déplié à la fois (comme les
  catégories des Référentiels) ; ouvert par défaut : le premier actif.
- **Interrupteur** :
  - état **actif** si le rôle a au moins un droit du module ; mixte visible par le compteur ;
  - **activer** accorde les **droits de base** du module (les droits « Consulter … » du module, avec le périmètre par
    défaut du rôle système, sinon `all`) ; pour un rôle système, le constructeur peut préférer ses droits par défaut du
    module ;
  - **désactiver** retire tous les droits du module, après confirmation (« Retirer les n droits du module X au rôle
    Y ? »). Refus si l'un d'eux est verrouillé (`LOCKED`) pour ce rôle ou retire à l'utilisateur son propre droit de
    gérer les rôles.
  - pas d'état stocké : le module est actif parce qu'il a des droits. La barre latérale suit déjà les droits.
- **Droit fin** : case, libellé, explication en dessous (texte secondaire), menu de périmètre à droite si le droit en a
  un, désactivé quand la case est vide. Mention « Modifié » quand un rôle système s'écarte de ses défauts (existant).
- Actions du rôle (renommer, revenir aux droits par défaut, supprimer) dans l'en-tête de droite.
- Chaque changement s'enregistre tout de suite (comme aujourd'hui), avec un message d'erreur en français en cas de refus.

## 8. Décisions prises après relecture (à vérifier par l'utilisateur)

1. **Inscrire sans toucher aux candidatures** : `info_meetings.manage` suffit pour inscrire et pour ajouter une fiche à la
   main (qui crée la personne et la candidature au passage) ; `info_meetings.validate` suffit pour valider les fiches
   reçues (création ou complément de candidature et de personne). Ni l'un ni l'autre n'exige
   `candidatures.update` ; le périmètre appliqué est celui du droit d'info collective sur le DAS de la réunion.
2. **Dépendances** : cocher un droit coche aussi son prérequis (« Consulter … » du même groupe ; `id_scan` et
   `info_meetings.validate` → `info_meetings.view` ; les quatre données sensibles → `candidatures.view`) ; décocher
   un « Consulter … » décoche les droits qui en dépendent. Le serveur applique la même règle (pas de combinaison
   inutile enregistrée).
3. **Interrupteur de module** : activer = **cocher tous les droits du module** (activation en masse), avec le périmètre
   par défaut du rôle système, sinon `das` pour un rôle personnalisé ; l'administrateur décoche ensuite ce qui ne
   convient pas. Désactiver = tout décocher, après confirmation. Les droits `LOCKED` ne bougent jamais ; le rôle
   Administrateur reste non modifiable (`RoleMatrix::editable()`). Un rôle qui n'a qu'un droit du module (le Formateur
   et ses actions CRM « Ses fiches ») apparaît actif avec « 4 droits sur 24 » : le désactiver retire bien ces droits.
4. **Questionnaires** : périmètres proposés = Tout l'organisme, Son DAS, Ses sessions (`own` : responsable ou créateur,
   comme partout), Ses séances (`AccessScope::Trainer` : formateur), sur le modèle des séances. Les mesures Qualiopi
   restent calculées sur tout l'organisme ; l'export RGPD garde l'exigence « Tout ».
5. **Données sensibles** : chaque donnée suit son droit partout où elle apparaît — RQTH et BOE de la fiche Région →
   `rqth.view` ; besoins d'adaptation → `adaptation.view` ; compte rendu d'entretien et son PDF →
   `interview_report.view` ; NIR (Région, « Votre situation », Cerfa, `EntryFacts`) → `sensitive.view`. L'export RGPD des
   candidatures exige les quatre.
6. **Réglages des formations** : deux droits, un par module qui possède l'écran : `sessions.settings` (règle d'abandon
   et suivi) et `admissions.settings` (livret d'apprentissage), tous deux rangés dans Formations.
7. **Barre latérale rangée selon les 5 modules** (décision de l'utilisateur) : chaque entrée va dans la section de son
   module — Catalogue sous Formation ; réglages du CRM sous Commercial ; réglages Finance et Marchés sous Finance ;
   règle d'abandon, livret d'apprentissage, salles et fermetures, formateurs à valider sous Formation ; modèles de
   questionnaires sous Qualité. Les sections « Admin · … » ne gardent que les droits du module Admin. Activer un module
   pour un rôle = sa section apparaît ; aucune entrée d'un autre module n'apparaît ailleurs. Guide et `docs/admin.md` mis
   à jour.
8. Il y a 7 rôles système, pas 8. Composant `Switch` shadcn à ajouter (aucun n'existe encore).

## 9. Ce qui reste au constructeur

- Nom exact des nouveaux droits et découpage précis des routes (inventaire complet des 44 routes de
  `admissions.candidatures.update` et des 12 de `settings.manage`), en suivant le § 5.
- Route d'activation / désactivation en masse (une requête, une transaction, une ligne d'audit par droit ou une ligne
  de synthèse).
- Mise à jour des tests existants (droits renommés), du guide (`docs/admin.md`, guide en ligne), du dictionnaire de
  données si une table change, du CHANGELOG.
- Contrôle : pour chaque rôle de l'organisme de démonstration, l'ensemble des écrans accessibles avant et après la
  migration est identique (test).
