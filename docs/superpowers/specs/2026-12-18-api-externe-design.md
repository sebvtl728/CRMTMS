# API externe d'Octopus-ERP — conception

Date : 2026-12-18. Statut : à valider.

## 1. Intention

Brancher Octopus à des outils extérieurs sans accès au reste des données :

- le **site web** de l'organisme lit le catalogue et les sessions à venir, et envoie les candidatures de son formulaire ;
- un **commanditaire** (ex. la CARSAT pour le MOAIJ) envoie la liste des stagiaires orientés vers une session ;
- un **tableau de bord externe** lit quelques chiffres.

Chaque ouverture est volontaire et réversible : une fonction n'existe pour un organisme que s'il l'allume, et un outil ne voit que ce que sa clé lui ouvre.

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :

1. Écran **Administration › API** : une ligne par fonction avec un interrupteur, **éteint par défaut**.
2. Cinq fonctions : catalogue, sessions et places libres, réception de candidatures, réception de listes de stagiaires, chiffres.
3. **Clés d'accès** par outil : création et révocation en un clic, secret affiché une seule fois, stocké haché ; une clé n'ouvre que les fonctions **cochées pour elle et allumées** pour l'organisme.
4. **Journal** des appels : clé, fonction, date, statut HTTP, durée, nombre d'éléments ; jamais de donnée personnelle.
5. Ce qui arrive de l'extérieur ne crée **rien directement** dans le CRM : une file « Reçues par l'API » dans Admissions, relue et validée par un gestionnaire.

Non-objectifs (pour cette version) :

- écrire autre chose que des réceptions à vérifier (pas de modification de formation, de session ni de dossier par l'API) ;
- OAuth, webhooks sortants, SDK ;
- choix des chiffres par l'utilisateur (la liste est fixe dans cette version, extensible par le code) ;
- inscription directe à une session (refusée par l'utilisateur : tout passe par la vérification).

Anti-objectifs (échec même si « ça marche ») :

- une clé qui atteint une donnée d'une fonction non cochée ou éteinte, ou d'un autre organisme ;
- une donnée personnelle (nom, e-mail, NIR…) dans le journal des appels, les logs ou `audit_logs` ;
- un secret de clé lisible en base ou réaffiché ;
- une fiche personne ou une candidature créée sans relecture humaine ;
- une constante « CARSAT » ou « MOAIJ » dans le code.

## 3. Contraintes

- Règles du dépôt : `tenant_id` + `BelongsToTenant` + `Rls::enable` sur toute table ; frontières de modules (`ModuleBoundariesArchTest`) ; aucun test de nom de rôle ; français ; jours de Paris ; centimes ; migrations après `2027_02_25_000001`.
- **Organisme** : résolu par le domaine de la requête (`ResolveTenant`), comme pour le web. La clé est ensuite cherchée sous RLS dans cet organisme : une clé d'un organisme ne marche jamais sur le domaine d'un autre.
- Sécurité : OWASP ASVS niveau 2 (V2 authentification, V4 contrôle d'accès, V7 journalisation, V11 limitation, V13 API).
- Admissions n'est importé par aucun autre module : Api ne peut pas l'appeler directement.
- **Appels de serveur à serveur uniquement** (décision de l'utilisateur) : le site web reçoit son formulaire puis appelle Octopus depuis son serveur ; la clé n'est jamais dans une page. Pas de CORS ; `api.md` interdit de placer une clé dans du JavaScript de navigateur. Une version « clé publique » pour navigateur est hors de cette version.

## 4. Approches envisagées

- **A. Module `Api` (socle) + fonctions déclarées par les modules** — retenue par l'utilisateur. `app/Modules/Api` porte clés, interrupteurs, journal, authentification, limitation et routes `/api/v1`. Chaque module déclare sa fonction dans son `boot()` (même règle que les tableaux de bord et « À traiter ») ; Api n'importe aucun module déclarant.
- B. Laravel Sanctum avec un utilisateur technique par outil : écartée (faux comptes dans la liste des utilisateurs, rôles sans rapport avec les fonctions de l'écran API).
- C. Réception dans la file des infos collectives (`info_meeting_entries`) : écartée (chaque ligne y appartient à une réunion ; il faudrait des réunions fictives ou rendre le lien facultatif partout).

## 5. Conception

### 5.1 Module Api (socle)

Dossier `tms/app/Modules/Api/`. Ne lit aucune table d'un autre module.

**Registre des fonctions** — `Api\Public\ApiFunctions::register(ApiFunction)` : clé stable, libellé, description, méthode et chemin, droit d'écran éventuel, et le gestionnaire (fermeture qui reçoit la requête validée et l'organisme courant, renvoie un tableau JSON-isable). Les cinq clés :

| Clé | Libellé | Adresse | Déclarée par |
|---|---|---|---|
| `catalogue.read` | Lire le catalogue des formations | `GET /api/v1/formations`, `GET /api/v1/formations/{id}` | Catalogue |
| `sessions.read` | Lire les sessions à venir et les places libres | `GET /api/v1/sessions` | Sessions |
| `candidatures.receive` | Recevoir des candidatures | `POST /api/v1/candidatures` | Admissions |
| `trainee_lists.receive` | Recevoir des listes de stagiaires | `POST /api/v1/listes-stagiaires` | Admissions |
| `figures.read` | Lire des chiffres | `GET /api/v1/chiffres` | Api (lit les services publics de Sessions et un registre où Admissions déclare ses comptes) |

Plus `GET /api/v1/moi` : nom de la clé et fonctions effectivement ouvertes (sans fonction, utile aux intégrateurs pour tester).

**Interrupteurs** — `tenants.settings.api.functions` = liste des clés allumées (absente = aucune). `ApiSwitches::enabled(key)`, `set(key, bool)`. Audit `api.function.enabled|disabled`.

**Clés** — table `api_keys` :

| Colonne | Note |
|---|---|
| `id` uuid v7, `tenant_id` | RLS |
| `name` | « Site web », « CARSAT »… (unique par organisme parmi les clés actives) |
| `prefix` | 8 caractères aléatoires, affichés à l'écran pour reconnaître la clé |
| `secret_hash` | sha256 hex du secret entier |
| `functions` | jsonb, liste des clés de fonctions cochées |
| `prescriber_organisation_id` | facultatif : organisation du CRM (ex. CARSAT) qui devient le **prescripteur** des candidatures validées reçues par cette clé (décision de l'utilisateur). Choisie à la création ou à la modification par la recherche d'organisations (`Crm\Public\Fiches`) ; Api stocke l'id, sans lire la table du CRM ; nom affiché par `Fiches`. Une organisation fusionnée ou supprimée : l'id est repris par la fusion (`FicheLinks`) ou ignoré à la validation. |
| `last_used_at`, `created_by`, `created_at`, `revoked_at`, `revoked_by` | |

Format du secret : `oct_<prefix>_<40 caractères base62 aléatoires>` (≈ 238 bits). Affiché **une seule fois** à la création (prop flash), jamais relu. Recherche par `prefix` puis `hash_equals(sha256(secret), secret_hash)` ; une clé introuvable fait quand même un calcul de hachage (temps constant). Révocation = `revoked_at` posé (la ligne reste pour le journal) ; pas de réactivation : on en crée une nouvelle. Pas d'expiration automatique (mon choix : un site web ne doit pas tomber en panne en silence ; la colonne « Dernier appel » permet de repérer une clé dormante). Audit `api.key.created|updated|revoked` (nom et fonctions, jamais le secret ni le hachage).

**Authentification et contrôle** — groupe de routes `api` (`routes/api.php`, préfixe `/api/v1`) : `ResolveTenant` → `AuthenticateApiKey` (en-tête `Authorization: Bearer …` seul, jamais en paramètre d'URL) → `throttle:api-key` → `AuthorizeApiFunction:<clé>` (fonction **allumée** pour l'organisme **et** cochée pour la clé ; sinon 403). Pas de session, pas de cookie, pas de CSRF. Réponses JSON uniquement ; erreurs `{ "erreur": { "code": "...", "message": "..." } }` en français ; 401 clé absente/invalide/révoquée (même message), 403 fonction fermée, 404, 422 (détail des champs), 429 avec `Retry-After`.

**Limitation** — par clé : 60 requêtes / minute en lecture, 30 / minute en réception (mon choix) ; avant authentification, 30 essais / minute par adresse IP pour freiner les essais de clés.

**Journal** — table `api_calls` : `tenant_id`, `api_key_id` (null si clé inconnue), `function` (null si aucune), `method`, `path_pattern` (le motif de route, jamais l'URL réelle ni la chaîne de requête), `status`, `duration_ms`, `items` (éléments renvoyés ou reçus), `ip_hash` (sha256 de l'IP + clé de l'application, pour repérer un abus sans garder l'IP en clair), `created_at`. Jamais le corps ni les paramètres. Écrit après la réponse (`terminate`). Si `ResolveTenant` ne trouve pas l'organisme ou le trouve suspendu, l'API répond en JSON (404 / 503), pas par la page HTML. Purge : 12 mois (`tms:api:purge-calls`, `ForEachTenant`, nuit).

**Écran Administration › API** (`/admin/api`, droit `api.manage`, module d'écran `admin`, par défaut accordé à `admin_organisme`, sans périmètre) :

```
API
Brancher un site web ou un outil externe. Chaque fonction est éteinte tant que vous ne l'allumez pas.
Adresse de l'API : https://<domaine>/api/v1   [Copier]   Documentation ↗

Fonctions
  Lire le catalogue des formations            [  ○]   GET /api/v1/formations
  Lire les sessions à venir et les places      [● ]   GET /api/v1/sessions
  Recevoir des candidatures                    [  ○]   POST /api/v1/candidatures
  Recevoir des listes de stagiaires            [  ○]   POST /api/v1/listes-stagiaires
  Lire des chiffres                            [  ○]   GET /api/v1/chiffres

Clés d'accès                                              [Nouvelle clé]
  Nom         Début de la clé   Fonctions          Dernier appel     
  Site web    oct_a1B2c3D4…     Catalogue, Sessions  18/12/2026 14:02   [Modifier] [Révoquer]

Journal des appels (100 derniers, filtre clé / fonction / statut)
  18/12/2026 14:02  Site web  Lire les sessions…  200  42 ms  12 éléments
```

Création : nom + cases des fonctions → boîte « Voici la clé, copiez-la maintenant : elle ne sera plus affichée » avec bouton Copier. Révocation : confirmation. Une fonction cochée mais éteinte est signalée « éteinte pour l'organisme » sur la ligne de la clé. Composants shadcn et tokens de `DESIGN.md`.

### 5.2 Catalogue — `catalogue.read`

Formations **actives** (`is_active`) seulement. Liste paginée (50 par page, `?page=`, filtre `?das=<id>`) : `id`, `code`, `intitule`, `das` (`id`, `libelle`), `duree_heures`, `duree_jours`, `public`, `prerequis`, `prix_entreprise_centimes`, `prix_particulier_centimes`, `code_rncp`, `code_rs`, `modifiee_le`. Détail : en plus `description`, `objectifs`, `methodes`, `evaluation`, `sanction`, `accessibilite`, `modalites_acces`, `resultats`. Jamais les champs personnalisés ni les notes internes. Lu par un nouveau `Catalogue\Public\ApiCatalogue` (ou une méthode de `Trainings`).

Mon choix : pas de case « publiée sur le site » dans cette version (toute formation active est publique). À ajouter si l'organisme garde des formations actives mais confidentielles.

### 5.3 Sessions — `sessions.read`

Sessions **inter**, non annulées, dont le **premier jour est aujourd'hui ou après** (jour de Paris), statut prévu ou confirmé ; filtres `?formation=<id>`, `?das=<id>`, `?du=AAAA-MM-JJ`, `?au=` ; tri par date ; paginée. Champs : `id`, `formation_id`, `intitule`, `debut`, `fin`, `heures_prevues`, `lieu` (texte ou ville de la salle/site, jamais une entreprise), `modalite`, `statut`, `capacite` (null si non renseignée), `inscrits` (dossiers vivants), `places_libres` (`max(0, capacité − inscrits)`, null sans capacité). Les intra et individuelles ne sortent jamais (elles nomment un client). Lu par un nouveau `Sessions\Public\ApiSessions` (même comptage que `SessionLookup::enrolmentsOfSessions`).

### 5.4 Réception — file « Reçues par l'API » (Admissions)

Table `api_receptions` (Admissions) — une ligne **par personne reçue** :

| Colonne | Note |
|---|---|
| `id`, `tenant_id` | RLS |
| `kind` | `candidature` \| `trainee_list` |
| `batch_id` | uuid commun aux lignes d'une même liste (null pour une candidature) |
| `api_key_id` | clé émettrice (le nom s'affiche, lu par `Api\Public\ApiKeys::names`) |
| `external_ref` | référence fournie par l'outil (facultative, ≤ 100), pour l'idempotence |
| `training_id`, `training_session_id` | facultatifs, vérifiés à la réception |
| `data` | **chiffré** (cast `encrypted:array`) : identité, coordonnées, message, champs libres |
| `status` | `pending` \| `validated` \| `discarded` |
| `consent_at` | date du consentement déclaré (candidature : obligatoire ; liste : date de réception, consentement porté par le commanditaire). **Survit** à l'effacement de `data` : preuve RGPD avec `api_key_id` et `received_at` (mon choix) |
| `received_at`, `reviewed_by`, `reviewed_at`, `discard_reason`, `person_id`, `candidature_id` | |

Comme `info_meeting_entries` : non journalisée ligne à ligne (personnelle), `data` effacé à la validation (les données vivent alors dans la fiche et la candidature) ou à l'écartement ; une ligne en attente depuis 6 mois est écartée et effacée (`tms:admissions:purge`). Anonymisation RGPD et export de la personne branchés comme le reste d'Admissions.

**Idempotence** : `(api_key_id, kind, external_ref)` unique quand `external_ref` est fourni ; un renvoi répond **200** avec l'id déjà reçu au lieu de doubler (201 sinon).

**`POST /api/v1/candidatures`** (JSON) :

```json
{
  "reference": "site-2026-00042",
  "formation_id": "0193…",          // facultatif ; ou "formation_code"
  "session_id": "0193…",            // facultatif, doit être une session de la formation
  "civilite": "Mme", "prenom": "Léa", "nom": "Martin",
  "email": "lea@example.org", "telephone": "06 12 34 56 78",
  "date_naissance": "1998-04-02",
  "adresse": "…", "code_postal": "69003", "ville": "Lyon",
  "message": "Je souhaite…",
  "consentement": true             // obligatoire, vrai
}
```

Obligatoires : `prenom`, `nom`, au moins `email` ou `telephone`, `consentement: true`. Réponse 201 `{ "id": "…", "statut": "a_verifier" }`. Champs inconnus ignorés ; textes bornés (message ≤ 5 000).

**`POST /api/v1/listes-stagiaires`** — JSON **ou** CSV :

- JSON : `{ "reference": "CARSAT-BC12", "formation_id"|"formation_code", "session_id", "stagiaires": [ { mêmes champs d'identité, "reference" facultative } ] }` ;
- CSV (`Content-Type: text/csv`, séparateur `;`, UTF-8, en-têtes `civilite;prenom;nom;email;telephone;date_naissance;code_postal;ville;reference`), `formation_id`/`session_id`/`reference` en paramètres de requête.

`formation_id` ou `formation_code` **obligatoire** pour une liste ; `session_id` facultatif mais, s'il est donné, session de cette formation, non annulée (mon choix : une liste sans formation ne se rangerait dans aucun DAS). Au plus 200 stagiaires par envoi. Validation **tout ou rien** : une ligne invalide → 422 avec les numéros de ligne et les champs, rien n'est reçu. Réponse 201 `{ "lot": "<batch_id>", "recus": 12, "deja_recus": 0 }`. Le consentement est porté par l'outil émetteur (convention avec le commanditaire) : pas de champ par ligne.

**Écran Admissions › Reçues par l'API** (droit `admissions.api_receptions.review`, à périmètre DAS par la formation ; sans formation : « Tout » seulement) : liste en attente (date, type, clé, formation, session, nom), regroupée par lot pour les listes. Pour chaque ligne, la même boîte de vérification que les infos collectives : personnes semblables proposées (`Trainees::search`), choix « nouvelle personne » ou « rattacher à X », correction des champs, puis **Valider** → fiche (créée ou complétée par `Trainees::create|updateProfile`) + candidature « Nouvelle » (`CandidatureWriter`) avec : origine (5.6), formation, session visée (`target_session_id`) si fournie, **prescripteur** = organisation liée à la clé si elle existe encore, numéro de prescription = référence de la ligne ou du lot (si fournie) ; ou **Écarter** avec motif. Action de lot « Valider toutes les lignes sans personne semblable » (comme `validateAllWithoutSimilar`). La comparaison et la validation sont **extraites** de `EntryReview` dans un service commun d'Admissions plutôt que copiées.

« À traiter » : ligne `admissions.api_receptions` (compteur des réceptions en attente dans le périmètre).

### 5.5 Chiffres — `figures.read`

`GET /api/v1/chiffres?du=AAAA-MM-JJ&au=AAAA-MM-JJ` (période par défaut : mois en cours, jours de Paris ; au plus 366 jours) ; par DAS (`?das=`) ou tous. Réponse :

```json
{
  "periode": { "du": "2026-12-01", "au": "2026-12-31" },
  "indicateurs": [
    { "cle": "sessions.a_venir", "libelle": "Sessions à venir", "valeur": 14, "unite": "nombre" },
    { "cle": "sessions.places_prevues", "libelle": "Places prévues", "valeur": 168, "unite": "nombre" },
    { "cle": "sessions.inscrits", "libelle": "Inscrits", "valeur": 121, "unite": "nombre" },
    { "cle": "sessions.taux_remplissage", "libelle": "Taux de remplissage", "valeur": 72.0, "unite": "pourcent" },
    { "cle": "candidatures.recues", "libelle": "Candidatures reçues", "valeur": 37, "unite": "nombre" },
    { "cle": "candidatures.par_etape", "libelle": "Candidatures par étape", "unite": "nombre",
      "detail": [ { "libelle": "Admis", "valeur": 12 } ] }
  ]
}
```

Mon choix, l'utilisateur n'ayant pas encore arrêté la liste : sessions (inter et intra, non annulées, commençant dans la période) et candidatures (créées dans la période, par étape). Aucun montant, aucune donnée personnelle. Registre `Api\Public\ApiFigures::register(clé, libellé, unité, fermeture(du, au, ?das))` : Sessions et Admissions déclarent leurs chiffres dans `boot()`, on en ajoute sans toucher au socle. Cache 5 min par organisme et filtres (`tenant:<id>:api:figures:<hash>`).

### 5.6 Réglage de l'origine

La candidature validée porte une **origine** (référentiel `contact_origin`, règle 7). Réglage sur l'écran API : « Origine des candidatures reçues » (liste du référentiel, facultatif ; `tenants.settings.api.origin_id`). Une valeur supprimée ou masquée depuis est ignorée à la validation (pas d'origine). Sans réglage, pas d'origine. Mon choix : un seul réglage pour toutes les clés (une origine par clé serait plus fine ; à ajouter si besoin).

### 5.7 Droits

- `api.manage` (Admin, sans périmètre) : écran API, interrupteurs, clés, journal.
- `admissions.api_receptions.review` (Admissions, périmètre `das` / `all`, prérequis `admissions.candidatures.view` et `create`) : file des réceptions.

Par défaut : `admin_organisme` les deux ; `direction` la file ; réglables dans la matrice des rôles.

### 5.8 Documentation

- `tms/docs/api.md` (nouvelle) : principe, création de clé, en-tête, adresses, paramètres, réponses, codes d'erreur, limites, exemples `curl` pour chaque fonction, exemple CSV, idempotence.
- `tms/docs/admin.md` : section « API » (écran, interrupteurs, clés, journal, bonnes pratiques : une clé par outil, révoquer à la fin d'un marché).
- `tms/docs/admissions.md` : file « Reçues par l'API ».
- `tms/docs/data-dictionary.md` : `api_keys`, `api_calls`, `api_receptions`.
- `tms/app/Modules/Api/CLAUDE.md` : notes d'architecture.
- `CHANGELOG.md` sous [Non publié].

### 5.9 Tests (Pest, TDD)

Socle : clé valide / inconnue / révoquée / mauvais format (401 identiques) ; fonction éteinte ou non cochée (403) ; clé d'un autre organisme sur ce domaine (401) ; secret jamais en base en clair ni réaffiché ; limitation (429) ; journal écrit sans corps ni paramètres ; purge. Écran : droits, création (secret une fois), révocation, interrupteurs, audit. Par fonction : champs exposés exacts (et absents : intra, inactives, champs personnalisés), places libres, pagination ; réceptions : validation, idempotence, tout-ou-rien CSV/JSON, 200 lignes max, données chiffrées en base, validation → fiche + candidature, écartement efface `data`, périmètre DAS ; chiffres : valeurs sur jeu connu, période bornée, budget de requêtes constant. Architecture : `ModuleBoundariesArchTest` (Api n'importe ni Admissions ni Sessions internes ; tables déclarées), test RLS des nouvelles tables.

## 6. Laissé au constructeur

- Nommage exact des classes et découpage des contrôleurs.
- Forme exacte des pages React (dans le cadre de 5.1 et `DESIGN.md`).
- Extraction précise du service commun à `EntryReview` et à la file API.
- Plafonds de limitation si les tests ou l'usage montrent mieux.
