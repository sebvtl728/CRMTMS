# Documentation d'utilisation par rôle — conception

Date : 2026-12-01. Statut : à valider. Livraison : une seule PR (textes, mécanique, jeu de démonstration et captures).

## 1. Intention

L'administrateur de l'organisme doit pouvoir transmettre à chaque utilisateur **la documentation de ce qu'il peut faire**, et rien d'autre : un formateur ne reçoit pas la doc d'un administrateur. Il l'envoie à **un utilisateur** (« au profil ») ou à **tous les utilisateurs d'un rôle** (« en masse »). Chaque destinataire reçoit un **lien**, qui ouvre sa documentation dans l'application.

Lecteurs : des utilisateurs **non techniques** (commerciaux, assistants, formateurs, direction). Le texte est en français, guidé pas à pas et illustré par de **vraies captures d'écran**.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Page **Ma documentation**, ouverte à tout utilisateur connecté, assemblée à partir de ses **droits réels** et de leurs **périmètres**. Cela vaut aussi pour les rôles personnalisés.
- Écran **Administration › Documentation** :
  - aperçu de la doc d'un rôle ou d'un utilisateur ;
  - envoi du lien par e-mail à un utilisateur, ou à tous les utilisateurs actifs d'un rôle ;
  - réglage d'un **mot d'accueil** et d'un **contact**.
- Une **section rédigée par sujet**, rattachée à un droit. Toute permission déclarée est couverte par au moins une section, et un test échoue sinon : un nouveau droit ne peut pas arriver sans sa documentation.
- Captures d'écran générées par un script Playwright, rangées dans le produit.
- Impression propre depuis le navigateur (feuille de style d'impression), ce qui permet d'en faire un PDF.

**Non-objectifs**
- Textes modifiables par l'organisme (décision de l'utilisateur : textes fixes, seuls le mot d'accueil et le contact se règlent).
- Lien public lisible sans compte (décision de l'utilisateur : la page est dans l'application et exige d'être connecté).
- Génération d'un PDF côté serveur (Gotenberg) : l'impression du navigateur suffit.
- Documentation d'exploitation ou d'installation (`install.md`, `release.md`, `connectors.md` côté serveur) : non concernée.

**Anti-objectifs** (ce qui ferait échouer le projet même si tout « marche »)
- Documenter une fonction que la personne ne peut pas utiliser, ou cacher une fonction qu'elle peut utiliser.
- Un texte technique : noms de droits (`crm.quotes.update`), commandes, jargon d'architecture.
- Une page qui révèle des données de l'organisme. La doc ne contient que du texte générique et des captures prises sur des données de démonstration.

## 3. Contraintes (CLAUDE.md)

- **Droits** :
  - aucun test sur un nom de rôle ; tout passe par les droits (`$user->can`) et leur périmètre (`Scopes::of`) ;
  - l'aperçu « par rôle » lit les droits du rôle et ses périmètres (`role_permission_scopes`, ligne absente = « Tout ») ;
  - le droit « Gérer les utilisateurs » (`users.manage`) protège l'écran d'administration : l'envoi de la doc fait partie de la gestion des comptes, et ce droit est verrouillé sur l'administrateur.
- **Multi-organismes** :
  - le mot d'accueil et le contact sont rangés dans `tenants.settings.guide`, sans nouvelle table ;
  - l'envoi en masse ne vise que les utilisateurs de l'organisme courant (RLS) ;
  - le job d'envoi porte le tenant (`TenantAwareJob`).
- **E-mail** :
  - nouveau modèle `user_guide`, modifiable dans « Modèles d'e-mails », où `{lien}` est obligatoire ;
  - envoi par `TenantMailer`, après commit, avec trois essais ;
  - un échec ne remonte jamais le texte du serveur.
- **Audit** : chaque envoi est journalisé (`guide.sent` : destinataire ou rôle, nombre de destinataires) sans adresse e-mail en clair. Toute modification du mot d'accueil ou du contact est journalisée aussi.
- **Sécurité du rendu** :
  - Markdown rendu côté serveur par `Str::markdown` (league/commonmark, déjà présent via Laravel), avec `html_input: escape` et `allow_unsafe_links: false` ;
  - le mot d'accueil et le contact sont affichés **comme du texte**, jamais interprétés.
- **Design** (demande explicite de l'utilisateur) : la documentation elle-même suit DESIGN.md :
  - concerne la page web, la version imprimée et l'e-mail ;
  - tokens Tailwind et composants shadcn existants uniquement ;
  - typographie : titres 600 serrés, corps 17 px interligne 1,47 ;
  - espacements sur la base de 8 px ;
  - rayons `rounded.lg` pour les encadrés et `rounded.sm` pour les captures ;
  - le bleu d'action unique pour les liens et boutons ;
  - aucune couleur ni valeur en dur, aucune ombre hors captures, aucun dégradé.
  
  Le HTML issu du Markdown est mis en forme par une classe de prose définie avec ces tokens, et non par les styles par défaut d'un plugin. L'e-mail part en texte simple.
- **Français** partout ; TDD.

## 4. Approches considérées

| | Approche | Gain | Coût | Verdict |
|---|---|---|---|---|
| A | Sections rédigées par sujet, chacune rattachée à un droit (et éventuellement à des périmètres) et déclarée par son module dans un registre. La page assemble les sections des droits détenus. | Juste pour tout rôle, personnalisé compris ; suit les changements de droits sans rien faire ; un nouveau module apporte ses pages. | Registre et test de couverture à écrire ; découpage par droit à soigner. | **Retenue** par l'utilisateur. |
| B | Une doc écrite à la main par rôle système (7 documents). | Rédaction plus directe. | Ne couvre pas les rôles personnalisés ; devient fausse dès qu'un admin change les droits d'un rôle. | Écartée. |
| C | Textes stockés en base de données. | Modifiables par l'organisme. | N'a de sens que pour des textes modifiables, refusés. | Écartée. |

## 5. Conception

### 5.1 Registre des sections (`Core\Guide`)

Le module `app/Modules/Core/Guide/` contient trois éléments.

**`GuideSection`** (objet valeur) décrit une section :
- `key`, unique, par exemple `crm.quotes.write` ;
- `chapter`, le chapitre, par exemple « Devis » ;
- `title` ;
- `order`, l'ordre dans le chapitre ;
- `file`, le chemin du fichier Markdown ;
- `requires`, la liste des droits **tous exigés** pour afficher la section (vide = section commune à tous). Exemple : « Envoyer un devis » exige `crm.quotes.view` et `crm.quotes.update`. C'est le choix du constructeur ; il évite d'expliquer un écran que la personne ne peut pas ouvrir ;
- `scopes`, en option : la section n'apparaît que si le périmètre du **premier** droit de `requires` est dans cette liste. Par exemple, la section « Mon planning » d'un formateur exige `sessions.seances.view` avec le périmètre « Ses séances » ; la section « Planning des séances » exige le même droit sur les autres périmètres.

**`UserGuide::register(GuideSection)`** : chaque module déclare ses sections dans son `boot`, comme `TodoSources` ou `Measures`. Les chapitres apparaissent dans l'ordre de leur premier enregistrement. Core enregistre d'abord le chapitre « Prise en main », puis ses sections d'administration.

**`UserGuide::for(GuideReader)`** renvoie, dans l'ordre, les chapitres et sections visibles. Chaque section est accompagnée de sa **phrase de périmètre**, calculée pour un droit à périmètre :
- Ses fiches : « Vous voyez les éléments dont vous êtes responsable ou que vous avez créés. »
- Ses DAS : « … ceux des DAS que vous suivez. »
- Tout : « … tout l'organisme. »
- Ses séances : « … les séances que vous animez. »

Les libellés sont tirés de `AccessScope`.

**`GuideReader`** fournit les droits et périmètres à partir de deux sources :
- un `User` : `can` et `Scopes::of` ;
- un `RoleModel` : ses permissions et `role_permission_scopes`, pour l'aperçu.

Le code d'assemblage ne connaît ni l'une ni l'autre.

### 5.2 Contenu

Les fichiers sont dans `resources/guide/<chapitre>/<section>.md`. Chaque fichier contient :
- un titre ;
- « À quoi ça sert » en une ou deux phrases ;
- des étapes numérotées, avec les menus, écrans et boutons **en gras**, exactement comme à l'écran ;
- des captures `![Légende](capture:crm-devis-liste)` ;
- des encadrés « Bon à savoir ».

Les références `capture:` sont résolues vers `/guide/captures/<nom>.png` (fichiers statiques dans `public/guide/captures/`).

**Découpage indicatif** (environ 30 sections, ajusté pendant la rédaction) :
- **Prise en main** (tous) : se connecter et 2FA ; le menu et l'accueil ; rechercher ; **À faire** ; son profil et son mot de passe ; obtenir de l'aide.
- **Entreprises et interlocuteurs** : consulter, créer et modifier, supprimer et restaurer, fusionner, formations d'intérêt.
- **Opportunités et pipeline** : consulter, faire avancer, supprimer.
- **Devis** : consulter ; préparer, envoyer, relancer, enregistrer la réponse ; supprimer un brouillon.
- **Actions et agenda** : à faire, planning, compte rendu, équipe.
- **Chiffre d'affaires et tableaux de bord.**
- **Catalogue et plaquettes** : consulter, gérer, supprimer.
- **Imports, exports, RGPD.**
- **Candidats** (Admissions) : candidatures, données sensibles, tests de positionnement, alternance.
- **Dossiers de formation** et **Sessions et inscriptions.**
- **Planning, présences, émargement**, avec une variante formateur (« Mon planning », saisir les présences, ouvrir l'émargement).
- **Livrets de suivi.**
- **Documents de formation** : conventions, convocations, attestations, signature en ligne.
- **Factures, règlements, relances, financeurs.**
- **Questionnaires de satisfaction.**
- **Qualité (Qualiopi).**
- **Administration** (droits Core) : utilisateurs, rôles, sociétés, référentiels, connecteurs, journal d'audit, paramètres, exports système.

La rédaction part des guides existants (`tms/docs/*.md`), réécrits pour un utilisateur non technique, sans nom de droit ni de commande. Les guides existants restent la référence pour les administrateurs techniques.

**Test de couverture** (choix du constructeur) : chaque couple (droit, périmètre autorisé par `Permissions::scopesFor`) de `Permissions::all()` est couvert par au moins une section qui s'affiche pour un lecteur ayant ce seul couple (et les droits « Consulter » prérequis). Un droit sans périmètre compte pour un couple. Cela donne environ 40 à 50 sections. Chaque fichier référencé existe, et chaque `capture:` citée existe dans `public/guide/captures/`.

### 5.3 Page « Ma documentation »

- Route `GET /aide` (`guide.show`), réservée aux utilisateurs connectés, sans autre droit.
- Accès par une entrée **Aide** dans le menu utilisateur (bas de la barre latérale), visible par tous, formateur compris.
- Le contenu de la page :
  - en tête, le **mot d'accueil** et le **contact** de l'organisme, s'ils sont renseignés ;
  - une phrase « Cette documentation correspond à vos droits actuels (rôle : *libellé*). ». Chaque utilisateur a **un rôle principal** (le libellé affiché) ; l'envoi « à tout un rôle » vise les utilisateurs dont c'est le rôle principal (choix du constructeur) ;
  - un sommaire des chapitres ;
  - les chapitres et leurs sections ;
  - un bouton **Imprimer** (`window.print`).
- La feuille d'impression masque le menu, fait commencer chaque chapitre sur une nouvelle page et garde les images en pleine largeur.
- Le HTML rendu de chaque section est mis en cache par fichier. Le contenu ne dépend d'aucun organisme ; la clé reprend le hash du fichier pour qu'une mise à jour l'invalide.

### 5.4 Administration › Documentation

- Route `admin/documentation`, droit `users.manage`. Entrée ajoutée au menu Administration.
- **Réglages** :
  - mot d'accueil : texte libre, 2 000 caractères au plus, affiché tel quel avec ses retours à la ligne ;
  - contact : 300 caractères au plus ;
  - enregistrement dans `tenants.settings.guide`.
- **Aperçu** : une liste permet de choisir un rôle (système ou personnalisé, par libellé) ou un utilisateur. La doc s'affiche telle que la personne la verra, sous un bandeau « Aperçu : documentation du rôle X ».
- **Envoyer** :
  - **À un utilisateur** : choix d'un utilisateur actif, puis **Envoyer le lien**. Le même bouton existe dans le menu d'actions de chaque ligne de **Administration › Utilisateurs**.
  - **À tout un rôle** : choix du rôle, puis confirmation « Envoyer à 12 utilisateurs actifs du rôle Commercial ? ». Les utilisateurs désactivés et les invitations non acceptées sont exclus.
  - Un message indique ensuite le nombre d'e-mails mis en file.
- Le nom du rôle n'intervient qu'au moment de choisir les destinataires (les utilisateurs portant ce rôle). Le contenu reçu dépend toujours des droits de chaque destinataire.

### 5.5 E-mail

- Modèle `user_guide`, intitulé « Lien vers la documentation » :
  - objet : « Votre documentation Octopus-ERP » ;
  - corps : « Bonjour {destinataire}, … {lien} … {organisme} » ;
  - variable obligatoire : `{lien}`, l'adresse absolue de `/aide`.
- Job `SendUserGuide` (`TenantAwareJob`, après commit), qui relit l'utilisateur au moment de l'envoi : un compte désactivé entre-temps ne reçoit rien.
- Le texte est rempli par `MailTemplates::render`. Envoi en texte simple (vue `mail/plain-text`), trois essais, échec journalisé sans texte du serveur.
- Pas de table d'envois : le journal d'audit et `connector_runs` suffisent.

### 5.6 Jeu de démonstration et captures d'écran

**Jeu de démonstration** (décision de l'utilisateur ; il n'en existe aucun aujourd'hui : la pile e2e ne crée qu'un administrateur et les référentiels) :
- commande `tms:demo:seed`, refusée en production (`APP_ENV=production`), idempotente ;
- remplit un organisme **fictif** en passant par les services d'écriture des modules (pas d'INSERT direct), via les services publics pour respecter les frontières ;
- contenu : sociétés, entreprises et interlocuteurs, opportunités à différentes étapes, devis (brouillon, envoyé, accepté), actions, formations et plaquettes, candidatures, dossiers, sessions avec séances et présences, factures et règlements, questionnaires, indicateurs Qualité ;
- **un compte par rôle système** (et un rôle personnalisé d'exemple), sans mot de passe dans le dépôt : mot de passe aléatoire affiché une seule fois par la commande, ou lu dans une variable d'environnement de la pile e2e ;
- réutilisable pour les présentations.

**Captures** :
- Un script Playwright `tests/e2e/guide/captures.spec.ts` est exclu de la suite normale et lancé par `npm run guide:captures` sur la pile e2e (port 8081), après `tms:demo:seed`.
- Il se connecte avec les comptes de démonstration, ouvre chaque écran et enregistre `public/guide/captures/<nom>.png` à 1280 px de large.
- Les captures sont versionnées dans le dépôt. Un tableau en tête du script relie chaque capture à son URL et à son compte.
- Les captures ne montrent que des données de démonstration fictives.

### 5.7 Documentation et livrables

- `tms/docs/admin.md` : nouvelle section « Documentation des utilisateurs ».
- `data-dictionary.md` : clé `settings.guide`.
- CLAUDE.md : bloc « Documentation par rôle », qui indique comment un module déclare ses sections et que le test de couverture l'exige.
- CHANGELOG.

## 6. Ce qui est laissé au constructeur

- Le découpage exact des sections et leurs titres, tant que chaque permission est couverte.
- La liste précise des captures et des comptes de démonstration nécessaires.
- La forme exacte de la liste de choix rôle / utilisateur sur l'écran d'administration (composants shadcn existants).
