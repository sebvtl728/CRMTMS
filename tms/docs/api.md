# API d'Octopus-ERP (v1)

Document à transmettre au prestataire qui branche un site web, l'outil d'un commanditaire ou un tableau de bord.

## Principe

- L'API sert à **brancher un serveur sur Octopus-ERP** : le serveur du site web, de l'outil du commanditaire ou du tableau de bord appelle l'API. **Ne mettez jamais la clé dans du JavaScript exécuté par le navigateur** ni dans une page publique : quiconque la lirait pourrait envoyer des candidatures au nom de votre site.
- Adresse : `https://<domaine de l'organisme>/api/v1/…` (le domaine désigne l'organisme).
- Chaque appel porte la clé dans l'en-tête `Authorization: Bearer oct_…`, jamais dans l'URL.
- Réponses en JSON, UTF-8. Aucun accès depuis un autre site (pas d'en-têtes CORS) : un appel fait par le navigateur d'un visiteur est refusé par celui-ci. Dates `AAAA-MM-JJ` (jours de Paris), montants en centimes entiers.
- Une fonction ne répond que si elle est **allumée** pour l'organisme (Administration › API) **et** cochée pour la clé.

## Obtenir une clé

Un administrateur ouvre **Administration › API**, allume les fonctions utiles, puis **Nouvelle clé** : nom de l'outil, fonctions cochées et, pour un commanditaire, l'organisation du CRM qui deviendra le prescripteur des candidatures reçues. La clé s'affiche **une seule fois** : copiez-la et rangez-la dans la configuration du serveur (variable d'environnement, coffre de secrets). Perdue ou divulguée : révoquez-la et créez-en une autre.

Tester la clé :

```bash
curl -H "Authorization: Bearer $OCTOPUS_CLE" https://formation.example.org/api/v1/moi
```

```json
{ "cle": { "nom": "Site web", "debut": "oct_a1B2c3D4" },
  "fonctions": [ { "cle": "catalogue.read", "libelle": "Lire le catalogue des formations" } ] }
```

## Adresses

| Fonction | Adresse |
|---|---|
| Tester la clé | `GET /api/v1/moi` |
| Lire le catalogue des formations | `GET /api/v1/formations`, `GET /api/v1/formations/{id}` |
| Lire les sessions à venir et les places libres | `GET /api/v1/sessions` |
| Recevoir des candidatures | `POST /api/v1/candidatures` |
| Recevoir des listes de stagiaires | `POST /api/v1/listes-stagiaires` |
| Lire des chiffres | `GET /api/v1/chiffres` |

### Catalogue — `GET /api/v1/formations`

Formations **actives** seulement, 50 par page. Paramètres : `page` (1 par défaut), `das` (id d'un domaine d'activité).

```json
{ "formations": [ { "id": "0193…", "code": "CAPCUI", "intitule": "CAP Cuisine",
    "das": { "id": "0193…", "libelle": "Hôtellerie-restauration" },
    "duree_heures": 400, "duree_jours": 57, "public": "…", "prerequis": "…",
    "prix_entreprise_centimes": 600000, "prix_particulier_centimes": 450000,
    "code_rncp": "RNCP36004", "code_rs": null, "modifiee_le": "2026-12-01" } ],
  "page": 1, "pages": 1, "total": 1 }
```

`GET /api/v1/formations/{id}` renvoie une formation active avec, en plus, ses textes de présentation (objectifs, méthodes, évaluation, accessibilité…). Formation inactive ou inconnue : 404.

### Sessions — `GET /api/v1/sessions`

Sessions **inter-entreprises**, prévues ou confirmées, dont le premier jour est aujourd'hui ou après. Les sessions intra et individuelles ne sortent jamais. Paramètres : `formation`, `das`, `du`, `au` (`au` ≥ `du`), `page`.

```json
{ "sessions": [ { "id": "0193…", "formation_id": "0193…", "intitule": "CAP Cuisine — janvier",
    "debut": "2027-01-11", "fin": "2027-06-30", "heures_prevues": 400,
    "lieu": "12 rue des Lilas, 69003 Lyon", "modalite": "presentiel", "statut": "confirmee",
    "capacite": 12, "inscrits": 9, "places_libres": 3 } ],
  "page": 1, "pages": 1, "total": 1 }
```

`places_libres` vaut `capacite − inscrits`, jamais moins de 0.

### Candidatures — `POST /api/v1/candidatures`

Le formulaire du site envoie une candidature (JSON). Elle n'entre pas directement dans le CRM : elle attend dans **Candidats › Reçues par l'API**, où un gestionnaire la vérifie.

```bash
curl -X POST https://formation.example.org/api/v1/candidatures \
  -H "Authorization: Bearer $OCTOPUS_CLE" -H "Content-Type: application/json" \
  -d '{"reference":"site-2026-00042","formation_code":"CAPCUI","civilite":"Mme","prenom":"Léa","nom":"Martin",
       "email":"lea@example.org","telephone":"06 12 34 56 78","message":"Je souhaite…","consentement":true}'
```

- Obligatoires : `prenom`, `nom`, `email` ou `telephone`, `consentement` = `true` (le candidat a accepté le traitement de ses données).
- Facultatifs : `reference` (100 caractères au plus), `formation_id` ou `formation_code`, `session_id` (une session de cette formation), `civilite` (`Mme` ou `M.`), `date_naissance`, `adresse`, `code_postal`, `ville`, `message`.
- Réponse **201** `{ "id": "…", "statut": "a_verifier" }`.
- **Renvoi sans doublon** : la même `reference` renvoyée par la même clé répond **200** avec le même `id`.

### Listes de stagiaires — `POST /api/v1/listes-stagiaires`

Un commanditaire (par exemple la CARSAT pour une session MOAIJ) envoie la liste de ses stagiaires, en JSON ou en CSV. La formation est obligatoire ; la session est facultative.

JSON :

```json
{ "reference": "CARSAT-BC12", "formation_code": "MOAIJ", "session_id": "0193…",
  "stagiaires": [ { "civilite": "M.", "prenom": "Karim", "nom": "Benali", "telephone": "06 98 76 54 32" } ] }
```

CSV (`Content-Type: text/csv`, séparateur `;`, UTF-8 ou Windows-1252, une ligne d'en-tête), métadonnées dans l'URL :

```bash
curl -X POST "https://formation.example.org/api/v1/listes-stagiaires?reference=CARSAT-BC12&formation_code=MOAIJ" \
  -H "Authorization: Bearer $OCTOPUS_CLE" -H "Content-Type: text/csv" --data-binary @stagiaires.csv
```

```
civilite;prenom;nom;email;telephone;date_naissance;code_postal;ville;reference
M.;Karim;Benali;;06 98 76 54 32;1990-02-14;69008;Lyon;BC12-01
```

- 200 stagiaires au plus par envoi. **Tout ou rien** : une ligne invalide fait refuser la liste entière (422, erreurs `stagiaires.3.email` en JSON ou `ligne 4.email` en CSV).
- Réponse **201** `{ "lot": "…", "recus": 12, "deja_recus": 0 }`.
- La même liste renvoyée avec la même `reference` répond **200** `{ "recus": 0, "deja_recus": 12 }` ; la même référence avec d'autres stagiaires : **409**.
- Le consentement des stagiaires est porté par le commanditaire (convention).

### Chiffres — `GET /api/v1/chiffres`

Indicateurs pour un tableau de bord : comptes et taux, jamais de montant ni de nom. Paramètres : `du`, `au` (par défaut le mois en cours ; 366 jours au plus), `das`. Mis en cache 5 minutes.

```json
{ "periode": { "du": "2026-12-01", "au": "2026-12-31" },
  "indicateurs": [
    { "cle": "sessions.a_venir", "libelle": "Sessions à venir", "valeur": 14, "unite": "nombre" },
    { "cle": "sessions.places_prevues", "libelle": "Places prévues", "valeur": 168, "unite": "nombre" },
    { "cle": "sessions.inscrits", "libelle": "Inscrits", "valeur": 121, "unite": "nombre" },
    { "cle": "sessions.taux_remplissage", "libelle": "Taux de remplissage", "valeur": 72.0, "unite": "pourcent" },
    { "cle": "candidatures.recues", "libelle": "Candidatures reçues", "valeur": 37, "unite": "nombre" },
    { "cle": "candidatures.par_etape", "libelle": "Candidatures par étape", "valeur": null, "unite": "nombre",
      "detail": [ { "libelle": "Identifié", "valeur": 25 }, { "libelle": "Admis", "valeur": 12 } ] } ] }
```

Sessions : non annulées (inter et intra) commençant dans la période ; le taux se calcule sur les sessions dont la capacité est renseignée (`null` sans place prévue). Candidatures : créées dans la période, par étape actuelle.

## Erreurs

Format : `{ "erreur": { "code": "…", "message": "…", "champs": { "nom": "…" } } }` (`champs` seulement en 422).

| Statut | Code | Cas |
|---|---|---|
| 401 | `cle_invalide` | clé absente, inconnue ou révoquée |
| 403 | `fonction_fermee` | fonction éteinte pour l'organisme ou non cochée pour la clé |
| 404 | `introuvable` / `fonction_inconnue` | élément ou adresse inconnus |
| 409 | `reference_deja_recue` | référence déjà reçue avec un autre contenu |
| 422 | `donnees_invalides` / `trop_de_lignes` | données refusées (détail par champ) / plus de 200 stagiaires |
| 429 | `trop_de_requetes` | limite atteinte ; réessayer après `Retry-After` secondes |

## Limites

- 60 requêtes par minute et par clé en lecture, 30 en réception.
- Chaque appel est journalisé (clé, fonction, date, statut, durée, nombre d'éléments) et visible dans Administration › API ; ni le contenu ni l'adresse IP en clair ne sont gardés. Le journal est effacé au bout de 12 mois.
