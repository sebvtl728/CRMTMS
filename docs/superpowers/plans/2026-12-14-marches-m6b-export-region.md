# Marchés M6b : fiche Région et fichier d'import stagiaires — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** recueillir dans Octopus les 58 données que la plateforme Région (LOCAL TRUST FORPRO SEM, Atexo) exige pour un stagiaire financé par un marché Région, les contrôler avec les règles de la plateforme, et produire pour un lot (ou un engagement) un CSV d'import qui passe avec 0 rejet.

**Architecture :** l'identité stable va sur la personne (CRM : `birth_name`, `nationality`, `birth_country`, `birth_place`, `birth_insee_code`, `nir` chiffré, écrits par `Crm\Public\Trainees::updateProfile`) ; la situation à l'entrée va dans une **fiche Région** par inscription (`region_entry_forms`, module Marches). Les listes fermées de la Région sont des référentiels par organisme (`region_*`, clé Région dans `meta.region_key`) semés depuis un fichier versionné converti de l'XLS ; les communes INSEE sont une table globale en lecture seule. `Marches\Region\RegionLines` calcule les 58 valeurs (lecture en lot) et `RegionLineCheck` (pur) leur applique les contrôles Atexo ; `RegionFile` écrit le CSV Windows-1252.

**Tech Stack :** Laravel 12 / PHP 8.4, PostgreSQL 17 (RLS), Inertia + React 19 / TS, Pest, bats.

**Spec :** `docs/superpowers/specs/2026-12-14-marches-m6b-export-region-design.md` (fait autorité). Notice Atexo : `~/Downloads/SEM_SFD_Import_Stagiaires_v2.1.pdf` § 2.6.1 (codes retour) ; listes : `~/Downloads/Format_Import_Stagiaire_Generer (2).xls` ; communes : `~/Downloads/Referentiel_INSEE_CODE_POSTAL.csv`.

## Global Constraints

- Interface, messages et erreurs en **français** ; dates de l'écran JJ/MM/AAAA, du fichier `aaaa-mm-jj` ; « aujourd'hui » = jour de Paris.
- Règle 7 : une colonne de liste stocke l'**id** d'un `reference_items` et se déclare par `ReferenceUsage::register` ; le comportement lit `meta.region_key`, `meta.proposed_from`, `meta.prescriber`, jamais le code ni le libellé.
- Frontières : Marches n'atteint Crm / Sessions que par `Crm\Public\*` / `Sessions\Public\*` ; Admissions alimente un registre de `Sessions\Public` ; aucun module n'importe Marches ni ne nomme `region_prescriber_codes`, `region_entry_forms`, `insee_communes` (ajoutées à `MARCHES_TABLES` de `tests/Arch/ModuleBoundariesArchTest.php`).
- Migrations numérotées **après** `2027_02_20_000005_…` : `2027_02_21_000001` à `2027_02_21_000006`, jouées par `pgsql_owner` ; liste `tms-new-table` (tenant_id, `Rls::enable`, `BelongsToTenant`, `Auditable` + `$auditPersonal`, `MorphAliases`, dictionnaire).
- **NIR** : cast `encrypted`, dans `Person::PERSONAL_FIELDS` et `$hidden` ; jamais dans les props Inertia, l'audit, les logs, les messages d'erreur ni un autre export que le fichier d'import ; en clair seulement dans le JSON de la fiche Région pour un utilisateur qui a `admissions.sensitive.view` (droit sans périmètre : `$user->can(...)`, constante `Marches\Region\RegionAccess::SENSITIVE`) ; ailleurs « renseigné » / « à renseigner », ou masqué `1 85 ** ** *** *** 91` dans la fiche.
- Droits : fiche Région lue avec `marches.view`, écrite avec `marches.manage` dans le périmètre de l'engagement, **ou** lue et écrite avec `sessions.dossiers.update` sur le dossier (`SessionLookup::canUpdateDossier`) ; sinon 404. Export et « non exporté » : `marches.manage` + périmètre (403). Aucun droit nouveau.
- Requêtes en nombre fixe (skill `tms-query-budget`) pour `RegionLines`, le bloc du dossier, la page engagement et l'export.
- Correspondances de format (pas des référentiels) : civilité `M.` → `1`, `Mme` → `2` ; nationalité `250` → `1`, pays de l'UE → `2`, autre → `3` ; booléens `O` / `N` (vide = non renseigné, jamais « N » par défaut) ; sans prescripteur : type = valeur de `region_prescriber_type` de clé `1` (« Aucun »), département `00`, prescripteur vide ; catégorie de public par défaut = clé `1` ; BOE proposé « Oui » = clé `1` (constantes de `Marches\Region\RegionKeys`). Âge au début de l'action (session `starts_on`) : 15 à 100 ans.
- Fichier d'import : nom `import_stagiaires_<slug du n° d'engagement ou « engagement »>_<aaaammjj Paris>.csv` ; séparateur `;` ; **aucun guillemet** (`;`, CR, LF dans une valeur → une espace) ; **Windows-1252** sans BOM (caractère hors table → `Str::ascii` du caractère) ; fins de ligne CRLF ; lignes complètes seulement ; pas de `XlsxExporter::neutralise`. En-tête = les 58 intitulés de l'onglet « Format Import Stag v1.1 », **à l'octet près** (espaces finales, espace insécable de la colonne 4, double espace de la colonne 54) — `Marches\Region\RegionFile::HEADER` :

```php
public const HEADER = [
    /*  1 */ 'N° contrat / convention',
    /*  2 */ 'Numéro action',
    /*  3 */ 'NIR / NIA ',
    /*  4 */ "Clé NIR\u{00A0}",
    /*  5 */ 'Civilité',
    /*  6 */ 'Nom d’usage',
    /*  7 */ 'Nom de naissance',
    /*  8 */ 'Prénom',
    /*  9 */ 'Date de naissance',
    /* 10 */ 'Nationalité',
    /* 11 */ 'Adresse - N° voie',
    /* 12 */ 'Adresse - Extension voie',
    /* 13 */ 'Adresse - Type de voie',
    /* 14 */ 'Adresse - Libellé de la voie',
    /* 15 */ 'Entrée, Immeuble, Bâtiment, Résidence…',
    /* 16 */ 'Mention spéciale (BP, CS...) - commune géographique',
    /* 17 */ 'Code postal',
    /* 18 */ 'Ville',
    /* 19 */ 'Cedex',
    /* 20 */ 'Code INSEE',
    /* 21 */ 'Téléphone portable',
    /* 22 */ 'Téléphone fixe',
    /* 23 */ 'Courriel',
    /* 24 */ 'Autres informations',
    /* 25 */ 'Type de prescripteur',
    /* 26 */ 'Département du prescripteur',
    /* 27 */ 'Prescripteur',
    /* 28 */ 'Objectif général ',
    /* 29 */ 'Situation professionnelle',
    /* 30 */ 'Inscrit à France Travail (O/N)',
    /* 31 */ 'Date d’inscription à France Travail',
    /* 32 */ 'Identifiant France Travail régional',
    /* 33 */ 'Identifiant France Travail national',
    /* 34 */ 'Code identifiant ALE',
    /* 35 */ 'Bénéficiaire de l\'ARE (O/N)',
    /* 36 */ 'Bénéficiaire autre allocation (CTAC, …) (O/N)',
    /* 37 */ 'Bénéficiaire du RSA (O/N)',
    /* 38 */ 'Bénéficiaire de l\'AAH (O/N)',
    /* 39 */ 'Bénéficiaire d’une Obligation d’Emploi ',
    /* 40 */ 'Sortant scolaire (moins d\'un an) (O/N)',
    /* 41 */ 'Niveau de fin de scolarité',
    /* 42 */ 'Dernière classe suivie',
    /* 43 */ 'Année de la dernière classe suivie',
    /* 44 */ 'Certification la plus élevée obtenue',
    /* 45 */ 'Niveau de la certification la plus élevée obtenue:',
    /* 46 */ 'Année d\'obtention de la certification',
    /* 47 */ 'Intitulé du dernier emploi occupé',
    /* 48 */ 'Catégorie socioprofessionnalle du dernier emploi',
    /* 49 */ 'Type de contrat de travail',
    /* 50 */ 'Année de fin de contrat',
    /* 51 */ 'Durée du dernier contrat de travail',
    /* 52 */ 'Domaine professionnel de la plus longue expérience',
    /* 53 */ 'Catégorie de public',
    /* 54 */ 'Le stagiaire bénéficie-t-il d\'une rémunération?  (O/N)',
    /* 55 */ 'Type de rémunération',
    /* 56 */ 'Pays de naissance',
    /* 57 */ 'Commune de naissance',
    /* 58 */ 'Régime de protection sociale',
];
```

- Tests : TDD, rouge vu avant le code ; **fichiers ciblés seulement**, jamais la suite entière (skill `tms-worktree-tests`). Depuis `tms/` du checkout principal, `W` = chemin absolu du `tms/` du worktree d'exécution :
  `T() { docker compose run --rm --no-deps -T -v "$W":/var/www/html -v "$PWD/vendor":/var/www/html/vendor -v "$PWD/.env":/var/www/html/.env:ro app php artisan test "$@"; }` — dans les étapes, « `T <fichiers>` ». pint et phpstan sur les fichiers touchés selon le skill ; front : `npm run lint && npm run types && npm run build` dans le conteneur `vite` monté sur le worktree. Tests de page : `cp -R public/build "$W/public/"` une fois.
- Commits en anglais, conventionnels, petits, terminés par la ligne `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Codes à zéro initial** : le CSV INSEE de la Région a perdu les zéros (`2001;ABBECOURT;2300`) et contient 3 183 lignes en double ; un stagiaire de l'Ain (`01000`, INSEE `01053`) doit être trouvé. Le chargeur complète à 5 caractères et dédoublonne. Test : Task 3 `it pads codes and skips duplicates`.
2. **Téléphone** stocké en E.164 (`+33612345678`) : le fichier écrit `0612345678` ; un numéro étranger (`+4915112345678`) bloque la ligne (code 315) au lieu de partir mal formé. Test : Task 10.
3. **Valeur hostile au CSV** : `;`, saut de ligne, ou caractère hors Windows-1252 (« Łukasz ») dans un nom ou une adresse : le fichier garde 58 colonnes par ligne, sans guillemet (« Lukasz »). Test : Task 12.
4. **Fuite du NIR** : ni la page engagement, ni le bloc du dossier, ni la fiche personne, ni l'audit, ni l'export RGPD, ni le JSON de la fiche sans droit sensible ne contiennent le NIR en clair. Tests : Tasks 4, 11.
5. **Inscription hors place** : un stagiaire en liste d'attente ou annulé sur le lot n'a ni fiche, ni ligne, ni place dans le fichier ; un abandon reste déclaré (il est entré dans l'action). Test : Task 9.

---

## Étape 1 — Référentiels Région, communes INSEE, identité de la personne

### Task 1 : Fichiers de données, NIR et pays (Core)

**Files :**
- Create : `tms/database/data/region_lists.json`, `tms/database/data/countries.json`, `tms/database/data/insee_communes.csv`
- Create : `tms/app/Modules/Core/Identity/Nir.php`, `tms/app/Modules/Core/Geo/Countries.php`
- Test : `tms/tests/Unit/NirTest.php`, `tms/tests/Unit/CountriesTest.php`

**Interfaces — Produces :**
- `region_lists.json` : `{"source": string, "lists": {"<liste>": [["<clé>", "<libellé brut de l'XLS>"], …]}}`, 16 listes nommées comme les cas `ReferenceList` de Task 2 ; clés en texte, sans espaces ; libellés **bruts** (nettoyés au chargement, Task 2).
- `countries.json` : `[["004", "Afghanistan"], …]` (191 pays, code ISO 3166 numérique sur 3 chiffres = clé Région).
- `Nir::parse(?string $input): ?string` — espaces, points, tirets ôtés, majuscules ; 13 caractères `^[1-478]\d{4}(\d{2}|2A|2B)\d{6}$`, ou 15 dont la clé est vérifiée ; rend les 13 caractères, `null` si invalide. `Nir::key(string $nir): string` (2 chiffres ; 2A → 19, 2B → 18 pour le calcul). `Nir::mask(string $nir): string`.
- `Countries::FRANCE = '250'`, `Countries::EU` (27 codes numériques, France comprise : 040 056 100 191 196 203 208 233 246 250 276 300 348 372 380 428 440 442 470 528 616 620 642 703 705 724 752), `all(): list<array{code: string, label: string}>` (par libellé), `label(?string $code): ?string`, `exists(?string $code): bool`, `nationalityKey(string $code): string` (`1` France, `2` UE, `3` autre).

- [ ] **Step 1 : convertir l'XLS** — écrire hors dépôt (scratchpad de session) ce script et le lancer avec le venv xlrd : `/private/tmp/claude-501/s/168540540559/scratchpad/xv/bin/python -I <script> ~/Downloads/"Format_Import_Stagiaire_Generer (2).xls" tms/database/data` (sans ce venv : `python3 -m venv` + `pip install xlrd`).

```python
import json, sys, xlrd
SHEETS = {'extension voie': 'region_street_extension', 'Type de voie': 'region_street_type',
  'Objectif général': 'region_general_objective', 'Situation prof': 'region_professional_situation',
  'BOE': 'region_boe', 'Niveau fin scolarité': 'region_school_level', 'Dernière classe': 'region_last_class',
  'Certif plus élevée': 'region_certification', 'Cat socioprof': 'region_socio_category',
  'Type de contrat de travail': 'region_contract_type', 'Durée dernier contrat': 'region_contract_duration',
  'Domaine professionnel exp': 'region_professional_domain', 'catégorie de public': 'region_public_category',
  'Type de rémunération': 'region_remuneration_type', 'Régime protection sociale': 'region_social_protection',
  'Type prescripteur': 'region_prescriber_type'}
book = xlrd.open_workbook(sys.argv[1])
def rows(name):
    s = book.sheet_by_name(name)
    return [[str(int(k)) if isinstance(k, float) else str(k).strip(), str(v)]
            for k, v in (s.row_values(r)[:2] for r in range(1, s.nrows))]
assert rows('Niveau certif') == rows('Niveau fin scolarité')  # colonnes 41 et 45 : même liste
with open(sys.argv[2] + '/region_lists.json', 'w', encoding='utf-8') as f:
    json.dump({'source': 'Format_Import_Stagiaire_Generer.xls (Format Import Stag v1.1), reçu le 2026-12-14',
               'lists': {l: rows(s) for s, l in SHEETS.items()}}, f, ensure_ascii=False, indent=1)
with open(sys.argv[2] + '/countries.json', 'w', encoding='utf-8') as f:
    json.dump(rows('Pays de naissance'), f, ensure_ascii=False, indent=1)
```

  Vérifier : `jq '.lists | map_values(length)' tms/database/data/region_lists.json` → street_type 63, certification 71, professional_situation 12, contract_type 11, prescriber_type 15, public_category 1 ; `jq length tms/database/data/countries.json` → 191.
- [ ] **Step 2 : copier les communes** — `cp ~/Downloads/Referentiel_INSEE_CODE_POSTAL.csv tms/database/data/insee_communes.csv` (ASCII, donc UTF-8 valide ; `file` le confirme ; 72 781 lignes avec l'en-tête `CODE_INSEE;NOM_COMMUNE;CODE_POSTAL`). Ne pas le retoucher : le chargeur (Task 3) normalise.
- [ ] **Step 3 : tests rouges** — `NirTest` : `parse('1 85 05 78 006 084')` = `'1850578006084'` ; `parse('185057800608491')` = `'1850578006084'` ; `parse('185057800608490')` = null (clé fausse) ; `parse('290022A004123')` = `'290022A004123'` et `key('290022A004123')` = `'04'` ; `key('1850578006084')` = `'91'` ; `parse('985057800608491')` = null ; `mask('1850578006084')` = `'1 85 ** ** *** *** 91'`. `CountriesTest` : `count(all())` = 191 ; `label('250')` = `'France'` ; `nationalityKey('250')` = `'1'`, `('276')` = `'2'`, `('004')` = `'3'` ; `exists('999')` faux ; tout code de `EU` existe.
- [ ] **Step 4 :** `T tests/Unit/NirTest.php tests/Unit/CountriesTest.php` → échec (classes absentes).
- [ ] **Step 5 :** implémenter `Nir` (pur) et `Countries` (lit `database_path('data/countries.json')` une fois par processus).
- [ ] **Step 6 :** mêmes tests verts ; pint.
- [ ] **Step 7 : commit** `feat(core): region source data, NIR and countries helpers`.

### Task 2 : Référentiels Région par organisme

**Files :**
- Create : `tms/app/Modules/Core/References/RegionLists.php`, `tms/app/Modules/Core/References/RegionReferenceSeeder.php`, `tms/database/migrations/2027_02_21_000001_seed_region_references.php`
- Modify : `tms/app/Modules/Core/References/ReferenceList.php`, `tms/app/Modules/Core/References/CapFormationReferenceSeeder.php` (appel en fin de `run`, et `meta.prescriber` sur `organisation_type` « Prescripteur »), `tms/app/Modules/Core/References/ReferenceController.php`, `tms/resources/js/pages/admin/references/index.tsx`, `tms/docs/admin.md` (§ 28)
- Test : `tms/tests/Feature/Core/RegionReferencesTest.php`

**Interfaces — Produces :**
- 16 cas de `ReferenceList` : `RegionStreetExtension = 'region_street_extension'`, `RegionStreetType`, `RegionGeneralObjective`, `RegionProfessionalSituation`, `RegionBoe`, `RegionSchoolLevel` (colonnes 41 et 45), `RegionLastClass`, `RegionCertification`, `RegionSocioCategory`, `RegionContractType`, `RegionContractDuration`, `RegionProfessionalDomain`, `RegionPublicCategory`, `RegionRemunerationType`, `RegionSocialProtection`, `RegionPrescriberType` (valeurs = noms des listes du JSON) ; libellés « Région – Extensions de voie », « Région – Types de voie », « Région – Objectifs généraux », « Région – Situations professionnelles », « Région – Obligation d'emploi (BOE) », « Région – Niveaux de scolarité et de certification », « Région – Dernières classes suivies », « Région – Certifications », « Région – Catégories socioprofessionnelles », « Région – Types de contrat », « Région – Durées du dernier contrat », « Région – Domaines professionnels », « Région – Catégories de public », « Région – Types de rémunération », « Région – Régimes de protection sociale », « Région – Types de prescripteur ».
- `ReferenceList::isRegion(): bool` (valeur préfixée `region_`), `ReferenceList::hasPrescriber(): bool` (`OrganisationType`).
- `RegionLists::items(): array<string, list<array{key: string, label: string}>>` (nettoyé, ordre de l'XLS) ; `RegionLists::clean(string $raw): string` ; `RegionLists::PROPOSED_FROM` : `region_professional_situation` ← `professional_situation` codes `salarie` → `2`, `demandeur-demploi` → `4`, `independant` → `1`, `etudiant` → `5` ; `region_school_level` ← `education_level` codes `sans-diplome` → `7`, `niveau-3-cap-bep` → `6`, `niveau-4-baccalaureat` → `4`, `niveau-5-bac-2` → `3`, `niveau-6-bac-3-bac-4` → `2`, `niveau-7-bac-5` → `1`, `niveau-8-doctorat` → `9`.
- `RegionReferenceSeeder::run(): void` (organisme courant ; idempotent par `(list, code)` corbeille comprise ; code = `'r'.$key` ; `meta` = `{region_key, proposed_from?: list<id>}`).
- Formulaire d'administration : champ « Clé Région » (`meta.region_key`, `nullable|string|max:10|regex:/^[0-9A-Za-z]+$/`, gardé si absent du formulaire) sur une liste `isRegion()` ; case « Prescripteur » (`meta.prescriber`) sur les types d'organisation.

- [ ] **Step 1 : tests rouges** — `it cleans the labels of the XLS` : `clean("4 - demandeur d'emploi (hors longue durée)")` = `"demandeur d'emploi (hors longue durée)"`, `clean('- - Salariés')` = `'Salariés'`, `clean("3 - 2de, 1ère de l\\'enseignement général ou 2e année de CAP ou BEP', '2de, 1ère de l\\'enseignement général'")` = `"2de, 1ère de l'enseignement général ou 2e année de CAP ou BEP"`, `clean('Niveau 4 : Bac')` inchangé ; `it loads every list` : nombre de valeurs par liste = street_extension 4, street_type **62** (« terre-plein » 60 en double écarté, 57 gardé), general_objective 10, professional_situation 12, boe 4, school_level 10, last_class 7, certification 71, socio_category 9, contract_type **10** (« Sans informations » sans clé écarté), contract_duration 5, professional_domain 22, public_category 1, remuneration_type 4, social_protection 2, prescriber_type 15 ; `it seeds an organisme once` : après `CapFormationReferenceSeeder::run` (deux fois), « Salariés » de `region_professional_situation` a `meta.region_key` = `'2'` et `meta.proposed_from` = [id de « Salarié »], aucune valeur en double ; le type d'organisation « Prescripteur » a `meta.prescriber` = true ; `it keeps a renamed value` : libellé modifié puis seeder relancé → inchangé ; `it edits the region key` : `PUT` admin d'une valeur `region_street_type` avec `region_key = '99'` → enregistrée, `'9 9'` → erreur ; la migration semée sur un organisme existant (lancer `up()` de la migration dans le test) donne les mêmes valeurs.
- [ ] **Step 2 :** `T tests/Feature/Core/RegionReferencesTest.php` → échec.
- [ ] **Step 3 :** implémenter `RegionLists` (règles de `clean` : texte avant le premier `', '` ; `\'` → `'` ; ôter un préfixe `^\d+\s*-\s*` ou `^-\s*-\s*` ; espaces réduits ; clé vide ou libellé déjà vu dans la liste : écarté), les cas de `ReferenceList`, `RegionReferenceSeeder` (appelé à la fin de `CapFormationReferenceSeeder::run`, dans le même `TenantContext::run`), la migration (par organisme comme `2027_02_17_000010_seed_commitment_references.php`, lit `RegionLists::items()`, résout `proposed_from` par code ; pose aussi `meta.prescriber = true` sur `organisation_type` de code `prescripteur` en gardant le `meta` existant ; `down()` supprime les listes `region_*` et retire `prescriber`), le contrôleur et la page d'administration.
- [ ] **Step 4 :** test vert + `T tests/Feature/Core/ReferencesTest.php tests/Arch` verts ; pint ; front lint/types.
- [ ] **Step 5 :** `docs/admin.md` § 28 : « Listes Région » (valeurs livrées, clé Région, ajout d'une valeur reçue de la Région), case « Prescripteur ».
- [ ] **Step 6 : commit** `feat(references): Région lists seeded per organisme`.

### Task 3 : Communes INSEE (table globale, chargement)

**Files :**
- Create : `tms/database/migrations/2027_02_21_000002_create_insee_communes_table.php`, `tms/app/Modules/Marches/Region/InseeCommunes.php`, `tms/app/Console/Commands/RegionLoadCommunes.php`, `tms/tests/Fixtures/insee_communes_sample.csv`
- Modify : `tms/config/tms.php` (`tenancy.unscoped_tables` + `'insee_communes'`, commentaire « Communes INSEE de la Région : publiques, communes à tous »), `tms/ops/migrate.sh`, `tms/ops/tests/install.bats`, `tms/ops/CLAUDE.md`, `tms/tests/Arch/ModuleBoundariesArchTest.php` (`MARCHES_TABLES` + `insee_communes|region_prescriber_codes|region_entry_forms`), `tms/docs/data-dictionary.md`
- Test : `tms/tests/Feature/Marches/InseeCommunesTest.php`

**Interfaces — Produces :**
- Table `insee_communes` (`insee_code` char(5), `name` string(100), `postal_code` char(5), clé primaire (`postal_code`, `insee_code`, `name`), index `insee_code`) ; la migration retire `insert, update, delete, truncate` au rôle d'exécution (`config('database.connections.pgsql.username')`, comme `2026_11_19_000004`).
- `InseeCommunes::load(string $path, string $connection = 'pgsql_owner'): int` — remplace tout dans une transaction ; codes complétés à gauche par `0` jusqu'à 5 (`2001` → `02001`, `2A004` intact), noms majuscules trimés, lignes en double ignorées ; rend le nombre de lignes gardées ; fichier illisible ou sans l'en-tête attendu → `RuntimeException` (rien n'est effacé).
- `InseeCommunes::communesOf(string $postalCode): list<array{insee_code: string, name: string}>` ; `InseeCommunes::names(string $postalCode, string $inseeCode): list<string>` ; `InseeCommunes::known(list<array{0: string, 1: string, 2: string}> $triplets): array<string, true>` (clés `cp|insee|NOM`, une requête).
- Commande `tms:region:load-communes {file? : CSV, défaut database/data/insee_communes.csv} {--database=pgsql_owner}` ; `ops/migrate.sh` la lance juste après `migrate`, **avec** les identifiants propriétaire : `DB_OWNER_USERNAME=tms_owner DB_OWNER_PASSWORD="$POSTGRES_OWNER_PASSWORD" compose run --rm --no-deps -T -e DB_OWNER_USERNAME -e DB_OWNER_PASSWORD app php artisan tms:region:load-communes --database=pgsql_owner`.

- [ ] **Step 1 : tests rouges** (données insérées et effacées par `DB::connection('pgsql_owner')`, `afterEach` qui vide la table) — `it pads codes and skips duplicates` : fixture de 6 lignes (`2001;ABBECOURT;2300`, `1053;BOURG EN BRESSE;1000`, `83069;HYERES;83400` deux fois, `83069;GIENS;83400`, `2A004;AJACCIO;20000`) → `load` rend 5, `communesOf('01000')` = `[['insee_code' => '01053', 'name' => 'BOURG EN BRESSE']]`, `names('83400', '83069')` = `['GIENS', 'HYERES']` ; `it refuses a file without the expected header` (table inchangée) ; `it is read only for the application` : `DB::table('insee_communes')->insert(...)` par la connexion par défaut lève une `QueryException` ; `known` sur 3 triplets en 1 requête ; la commande sur la fixture affiche « 5 communes chargées. ». Dans `install.bats` (test d'installation existant) : la ligne `tms:region:load-communes` est présente, porte `DB_OWNER`, et suit `migrate --database`.
- [ ] **Step 2 :** `T tests/Feature/Marches/InseeCommunesTest.php` → échec ; `bats ops/tests/install.bats` → échec.
- [ ] **Step 3 :** implémenter migration, configuration, service, commande, `migrate.sh` (commentaire : « communes INSEE de la Région, table en lecture seule pour tms_app »), arch test.
- [ ] **Step 4 :** `T tests/Feature/Marches/InseeCommunesTest.php tests/Arch` verts ; `shellcheck -x ops/migrate.sh && bats ops/tests/install.bats` verts ; charger le vrai fichier une fois en dev (`docker compose exec app php artisan tms:region:load-communes`) → environ 69 600 communes, `communesOf('44000')` non vide.
- [ ] **Step 5 :** dictionnaire (`insee_communes`, hors organisme, lecture seule) ; `ops/CLAUDE.md` (étape de `migrate.sh`).
- [ ] **Step 6 : commit** `feat(marches): INSEE communes reference loaded by migrate.sh`.

### Task 4 : Identité administrative de la personne (CRM)

**Files :**
- Create : `tms/database/migrations/2027_02_21_000003_add_region_identity_to_people.php`
- Modify : `tms/app/Modules/Crm/People/Person.php`, `tms/app/Modules/Crm/Public/Trainees.php`, `tms/app/Modules/Crm/People/PersonController.php` (prop `administrative` de `show`), `tms/app/Modules/Crm/Gdpr/PersonDataExport.php` (`identite`), `tms/resources/js/pages/crm/people/show.tsx`, `tms/docs/data-dictionary.md` (`people`), `tms/app/Modules/Crm/CLAUDE.md`, `tms/CHANGELOG.md`
- Test : `tms/tests/Feature/Crm/TraineesRegionIdentityTest.php`, `tms/tests/Feature/Crm/Gdpr/AnonymiserTest.php`, `tms/tests/Feature/Crm/Gdpr/PersonDataExportTest.php`

**Interfaces — Consumes :** `Nir`, `Countries` (Task 1).
**Interfaces — Produces :**
- Colonnes `people` : `birth_name` string(255) null, `nationality` char(3) null, `birth_country` char(3) null (codes numériques de `Countries`), `birth_place` string(255) null, `birth_insee_code` char(5) null, `nir` text null (chiffré, aucun index). Les six dans `Person::PERSONAL_FIELDS` (donc effacés par l'anonymisation et masqués dans l'audit) ; `nir` dans `$hidden`.
- `Trainees::PROFILE_FIELDS` + `birth_name`, `nationality`, `birth_country`, `birth_place`, `birth_insee_code`, `nir` ; règles : `nationality`/`birth_country` `Countries::exists` (« Pays inconnu. »), `birth_insee_code` `^(\d{5}|2[AB]\d{3})$` (« Code INSEE invalide. »), `birth_name` sans chiffre (« Le nom de naissance ne doit pas contenir de chiffres. »), `nir` : `Nir::parse` non nul (« N° de sécurité sociale invalide (13 caractères, ou 15 avec la clé). »), stocké sur 13 caractères.
- `Trainees::identities(list<string> $personIds): array<string, array{civility: ?string, last_name: string, first_name: ?string, birth_name: ?string, birth_date: ?string, nationality: ?string, birth_country: ?string, birth_place: ?string, birth_insee_code: ?string, nir: ?string, email: ?string, phone: ?string, mobile: ?string, address_line1: ?string, address_line2: ?string, postal_code: ?string, city: ?string, professional_situation_id: ?string, education_level_id: ?string}>` — une requête, personnes anonymisées exclues, corbeille comprise ; **seule porte** du NIR en clair hors de la personne.
- Prop `administrative` de la fiche personne : seulement les champs remplis, `nationality`/`birth_country` en libellés, `nir` = « renseigné » (jamais la valeur, même masquée : le CRM ne dépend pas d'un droit d'Admissions) ; section « Identité administrative » en lecture, absente si vide.
- Export RGPD `identite` : `nom_de_naissance`, `nationalite`, `pays_de_naissance`, `commune_de_naissance`, `code_insee_naissance`, `nir` = « renseigné » ou null.

- [ ] **Step 1 : tests rouges** — `updateProfile($id, ['nir' => '1 85 05 78 006 084 91', 'nationality' => '250', 'birth_name' => 'Martin'])` → `identities([$id])[$id]['nir']` = `'1850578006084'`, la colonne brute (`DB::table('people')->value('nir')`) ≠ `'1850578006084'` (chiffrée) ; NIR à clé fausse → `ValidationException` au message ci-dessus ; `nationality = '999'` refusé ; `birth_name = 'Martin2'` refusé ; l'audit de la mise à jour ne contient pas `1850578006084` (`AuditLog` sérialisé) ; `identities` de 2 puis 5 personnes : même nombre de requêtes (1) ; page `crm/people/show` : `administrative.nir` = « renseigné », et le JSON des props ne contient pas `1850578006084` ; personne sans ces champs : `administrative` = `[]`. `AnonymiserTest` : les six champs à null après anonymisation. `PersonDataExportTest` : `identite.nir` = « renseigné », la valeur absente du JSON.
- [ ] **Step 2 :** `T tests/Feature/Crm/TraineesRegionIdentityTest.php tests/Feature/Crm/Gdpr/AnonymiserTest.php tests/Feature/Crm/Gdpr/PersonDataExportTest.php` → échec.
- [ ] **Step 3 :** migration (owner), modèle (`'nir' => 'encrypted'`), `Trainees` (règles dans `updateProfile` et `profileRules` ; `create` ne les accepte pas), contrôleur, export, page.
- [ ] **Step 4 :** tests verts + `T tests/Feature/Crm/TraineesInfoMeetingTest.php tests/Feature/Admissions tests/Arch` verts (appelants de `updateProfile`) ; pint, phpstan, front.
- [ ] **Step 5 :** dictionnaire, `Crm/CLAUDE.md` (« Identité administrative : NIR chiffré, lu seulement par `Trainees::identities` »), CHANGELOG `[Non publié]` « Ajouté » : listes Région, communes INSEE, identité administrative.
- [ ] **Step 6 : commit** `feat(crm): administrative identity of a person with an encrypted NIR`.

## Étape 2 — Engagement, lot, session et codes prescripteurs

### Task 5 : Champs Région de l'engagement, du lot et de la session

**Files :**
- Create : `tms/database/migrations/2027_02_21_000004_add_region_fields_to_commitments.php`
- Modify : `tms/app/Modules/Marches/Commitments/PublicCommitment.php`, `CommitmentLot.php`, `CommitmentSessionLink.php`, `CommitmentWriter.php` (`validate`, `validateLot`), `tms/app/Modules/Marches/Links/SessionLinks.php`, `tms/app/Modules/Marches/Http/CommitmentLinkController.php`, `tms/app/Modules/Marches/Http/CommitmentController.php` (`fields`, lots de `show`), `tms/app/Modules/Marches/Blocks/SessionCommitmentBlock.php`, `tms/app/Modules/Marches/MarchesServiceProvider.php` (`registerReferenceUsage`), `tms/routes/marches.php`, `tms/resources/js/pages/marches/form.tsx`, `tms/resources/js/components/marches/lots-editor.tsx`, `tms/resources/js/components/marches/session-commitment-block.tsx`, `tms/docs/data-dictionary.md`
- Test : `tms/tests/Feature/Marches/RegionCommitmentFieldsTest.php`

**Interfaces — Produces :**
- `public_commitments.region_export` boolean défaut false (« Export plateforme Région ») ; `commitment_lots.region_agora` boolean défaut **true**, `region_contract_number` string(50) null, `region_general_objective_id` FK `reference_items` null (`ReferenceUsage` `RegionGeneralObjective`), `region_remuneration_open` boolean défaut false ; `commitment_session_links.region_action_number` string(50) null.
- `CommitmentWriter` : clés absentes = inchangées (création : valeurs par défaut de la base) ; `region_general_objective_id` valeur active de la liste ou celle déjà posée.
- `SessionLinks::setRegionActionNumber(PublicCommitment $commitment, string $sessionId, ?string $number, User $by): CommitmentSessionLink` — session rattachée à un lot de cet engagement, sinon 404 ; trim, vide → null, 50 au plus. Route `PUT marches/{commitment}/sessions/{sessionId}/region-action` (`region_action_number`), groupe `marches.manage` + `CommitmentController::manageable`.
- Bloc de session : `linked.region_action_number` et `linked.region_export` (champ « N° d'action Région » éditable si `can_detach`, seulement quand l'engagement a `region_export`).

- [ ] **Step 1 : tests rouges** — création d'un engagement sans `region_export` → false ; mise à jour avec `region_export = true` puis sans la clé → reste true ; lot créé → `region_agora` true, `region_remuneration_open` false ; lot avec un objectif d'une autre liste → erreur « Valeur inconnue. » ; objectif utilisé non supprimable du référentiel ; `PUT …/region-action` (`' AC-2026-114 '`) → `'AC-2026-114'` ; session d'un autre engagement → 404 ; lecteur sans gestion → 403 ; props de la page engagement : `commitment.region_export`, lots avec les quatre champs ; bloc de session : `region_action_number`.
- [ ] **Step 2 :** `T tests/Feature/Marches/RegionCommitmentFieldsTest.php` → échec.
- [ ] **Step 3 :** migration, modèles (`fillable`, casts booléens), écrivain, service, route, contrôleur, bloc ; écrans : case « Export plateforme Région » du formulaire ; sur un lot (visible si l'engagement l'a) « Action interfacée AGORA », « N° de convention Région (si différent) », « Objectif général par défaut », « Action ouverte à rémunération ».
- [ ] **Step 4 :** vert + `T tests/Feature/Marches/CommitmentWriterTest.php tests/Feature/Marches/CommitmentPagesTest.php tests/Feature/Marches/BlocksTest.php tests/Feature/Marches/LinksTest.php` verts ; pint, phpstan, front.
- [ ] **Step 5 :** dictionnaire (trois tables).
- [ ] **Step 6 : commit** `feat(marches): Région export settings of a commitment, its lots and sessions`.

### Task 6 : Codes prescripteurs Région

**Files :**
- Create : `tms/database/migrations/2027_02_21_000005_create_region_prescriber_codes_table.php`, `tms/app/Modules/Marches/Region/RegionPrescriberCode.php`, `tms/app/Modules/Marches/Region/PrescriberCodes.php`, `tms/app/Modules/Marches/Blocks/PrescriberCodeBlock.php`, `tms/app/Modules/Marches/Http/RegionPrescriberController.php`, `tms/resources/js/pages/marches/prescriber.tsx`
- Modify : `tms/app/Modules/Crm/Public/Fiches.php`, `tms/app/Modules/Marches/MarchesServiceProvider.php` (morph alias `region_prescriber_code`, `FicheBlocks::register('organisation', 'marches.region-prescriber', …)`, `ReferenceUsage` `RegionPrescriberType`), `tms/routes/marches.php`, `tms/docs/data-dictionary.md`, `tms/CHANGELOG.md`
- Test : `tms/tests/Feature/Marches/RegionPrescriberCodesTest.php`

**Interfaces — Produces :**
- Table `region_prescriber_codes` : `id`, `tenant_id`, `organisation_id` FK `organisations` (cascade) **unique**, `prescriber_type_id` FK `reference_items`, `department` char(2) null, `region_key` string(20) null, `updated_by`, horodatages ; RLS ; `Auditable`.
- `Fiches::prescriberFacts(list<string> $organisationIds): array<string, array{postal_code: ?string, prescriber: bool}>` (corbeille comprise ; `prescriber` = un type porte `meta.prescriber`) — deux requêtes au plus.
- `PrescriberCodes::forOrganisations(list<string> $ids): array<string, array{prescriber_type_id: string, department: ?string, region_key: ?string}>` (une requête) ; `PrescriberCodes::save(string $organisationId, array $data, User $by): RegionPrescriberCode` (`prescriber_type_id` requis, valeur de `region_prescriber_type` ; `department` `^(\d{2}|2A|2B)$` (« Département sur 2 caractères (ex. 44). ») ; `region_key` 20 au plus) ; `PrescriberCodes::proposedDepartment(?string $postalCode): ?string` (2 premiers chiffres ; `20…` et `97…` → null).
- Bloc de fiche organisation « Région » (`marches.view`) : visible si `prescriberFacts[...]['prescriber']` ou si un code existe ; une ligne « Type · département · clé » ; action « Code prescripteur Région » → `GET marches/prescribers/{organisationId}` (page `marches/prescriber`, `marches.manage`), `PUT` même chemin.

- [ ] **Step 1 : tests rouges** — `save` crée puis met à jour (une ligne par organisation) ; département `4` refusé, `2A` accepté ; type d'une autre liste refusé ; `proposedDepartment('44000')` = `'44'`, `('20000')` null ; bloc : organisation de type « Prescripteur » sans code → bloc avec action ; organisation sans ce type et sans code → pas de bloc ; utilisateur sans `marches.view` → pas de bloc ; page et `PUT` sans `marches.manage` → 403 ; organisation inconnue → 404 ; `prescriberFacts` de 2 puis 6 organisations : même nombre de requêtes.
- [ ] **Step 2 :** `T tests/Feature/Marches/RegionPrescriberCodesTest.php` → échec.
- [ ] **Step 3 :** implémenter (page : type (liste), département (proposé), clé Région, texte d'aide « La liste des prescripteurs de la Région se trouve dans votre compte de l'Extranet »).
- [ ] **Step 4 :** vert + `T tests/Arch tests/Feature/Marches/BlocksTest.php` verts ; pint, phpstan, front.
- [ ] **Step 5 :** dictionnaire ; CHANGELOG « Ajouté » : réglages Région de l'engagement, du lot, n° d'action, codes prescripteurs.
- [ ] **Step 6 : commit** `feat(marches): Région prescriber codes of an organisation`.

## Étape 3 — Fiche Région

### Task 7 : Données d'entrée publiées par Sessions et Admissions

**Files :**
- Create : `tms/app/Modules/Sessions/Public/EntryFacts.php`, `tms/app/Modules/Admissions/Candidatures/CandidatureEntryFacts.php`
- Modify : `tms/app/Modules/Sessions/Public/SessionLookup.php`, `tms/app/Modules/Admissions/AdmissionsServiceProvider.php` (`EntryFacts::register` dans `boot()`), `tms/app/Modules/Sessions/CLAUDE.md`, `tms/app/Modules/Admissions/CLAUDE.md`
- Test : `tms/tests/Feature/Admissions/CandidatureEntryFactsTest.php`

**Interfaces — Produces :**
- `SessionLookup::canUpdateDossier(User $viewer, string $dossierId): bool` (= `Billing::allows($viewer, Permissions::DOSSIERS_UPDATE, $dossierId)`).
- `EntryFacts::register(\Closure $provider)` — `$provider(list<string> $dossierIds): array<string, array{person_id: string, france_travail_id: ?string, rqth: bool, nir: ?string}>` ; `EntryFacts::forEnrolments(list<string> $enrolmentIds): array<string, array{france_travail_id: ?string, rqth: bool, nir: ?string}>` — même règle que `Prescriptions::forEnrolments` (inscription de la personne de la candidature seulement), deux requêtes plus celles du fournisseur.
- `CandidatureEntryFacts::forDossiers(list<string> $dossierIds): array` — candidature du dossier ; `nir` = première valeur non vide d'un champ personnalisé de type `CustomFieldType::Nir` de l'entité `candidature` (passée par `Nir::parse`), sinon null.

- [ ] **Step 1 : tests rouges** — dossier à deux stagiaires dont le candidat : seule l'inscription du candidat a des données (`france_travail_id` `'1234567A'`, `rqth` true, `nir` du champ personnalisé) ; sans candidature → absent ; champ NIR vide → `nir` null ; sans fournisseur enregistré → `[]` ; `canUpdateDossier` vrai avec `sessions.dossiers.update` « Tout », faux sans ; 2 puis 5 dossiers : même nombre de requêtes.
- [ ] **Step 2 :** `T tests/Feature/Admissions/CandidatureEntryFactsTest.php` → échec.
- [ ] **Step 3 :** implémenter sur le modèle de `Prescriptions` / `CandidaturePrescriptions`.
- [ ] **Step 4 :** vert + `T tests/Arch` ; pint, phpstan.
- [ ] **Step 5 :** notes `Sessions/CLAUDE.md`, `Admissions/CLAUDE.md` (registre `EntryFacts`, données sensibles transmises : Marches ne les montre qu'avec `admissions.sensitive.view`).
- [ ] **Step 6 : commit** `feat(sessions): entry facts of a trainee published by the candidature`.

### Task 8 : Contrôle d'une ligne (`RegionLineCheck`, pur)

**Files :**
- Create : `tms/app/Modules/Marches/Region/RegionLineCheck.php`, `tms/app/Modules/Marches/Region/RegionKeys.php`
- Test : `tms/tests/Unit/RegionLineCheckTest.php`

**Interfaces — Consumes :** `Nir`.
**Interfaces — Produces :**
- `RegionKeys` : `CIVILITY = ['M.' => '1', 'Mme' => '2']`, `NO_PRESCRIBER_TYPE = '1'`, `NO_PRESCRIBER_DEPARTMENT = '00'`, `DEFAULT_PUBLIC_CATEGORY = '1'`, `BOE_YES = '1'`, `UNKEYED = '?'` (valeur de liste sans `meta.region_key`), `MIN_AGE = 15`, `MAX_AGE = 100`.
- `RegionLineCheck::check(array $values, array $context): list<array{column: int, code: ?string, message: string}>` — `$values` : `array<int, string>` indexé 1 à 58, chaînes déjà au format du fichier (vide = absent) ; `$context` : `array{agora: bool, remuneration_open: bool, action_starts_on: ?string, commune_known: bool}`. Une ligne est complète quand la liste est vide (toutes les erreurs de la plateforme sont bloquantes). Codes Atexo du PDF § 2.6.1 ; messages en français d'Octopus (fautes du PDF corrigées) ; `code` null pour les contrôles sans code (tableau des pages 17-18 du PDF, et présences non codées).
- Correspondance colonne → contrôles (présence / format / clé hors référentiel) : 1 → 101 ; 2 → 103 (« Rattachez la session au lot et saisissez son n° d'action Région. ») ; 3-4 si `agora` → présence (null, « Aucune valeur renseignée pour le champ NIR. ») et validité (null, « Le NIR et sa clé ne sont pas valides. ») ; 5 → 201 / 202 ; 6 → 203 / 204 / 205 ; 7 → 206 (si Madame ou `agora`) / 207 / 208 ; 8 → 209 / 210 / 211 ; 9 → 212 / 213 / 214 / 215 ; 10 → 301 / 302 ; 11 → null (numérique, 5 au plus) ; 12 → null (clé) ; 13 → null (présence, clé) ; 14 → 303 / 304 ; 15 → 305 ; 16 → 306 ; 17 → 307 / 308 ; 18 → 309 ; 19 → 310 / 311 ; 20 → 312 / 313 ; 17+18+20 → 314 si `! commune_known` ; 21 → null (présence) / 315 ; 22 → 316 ; 23 → null (présence) / 317 ; 24 → 318 ; 25 → 319 / 320 ; 26 → 321 / 322 (deux chiffres) ; 27 → 323 si type ≠ `1` ; 28 → null (présence, clé) ; 29 → 326 / 327 ; 30 → 328 / 329 ; 31 → 330 ; 32-33 → 331 (15 au plus) ; 34 → 332 ; 35 à 38 → 333 à 340 ; 39 → 341 / 342 ; 40 → 343 / 344 ; 41 → 345 / 346 ; 42 → 347 / 348 ; 43 → 349 ; 44 → 350 / 351 ; 45 → null (présence) / 352 ; 46 → 353 ; 47 → 354 ; 48 → 355 / 356 ; 49 → 357 ; 50 → 358 ; 51 → 359 ; 52 → 360 ; 53 → null (clé) ; 54 → null (présence si `remuneration_open`, O/N) ; 55 → null (présence si 54 = `O`, clé) ; 56 → null (3 chiffres) ; 57 → null (`^(\d{5}|2[AB]\d{3})$`) ; 58 → null (clé). « Clé » = valeur égale à `RegionKeys::UNKEYED`.

- [ ] **Step 1 : tests rouges** — partir d'une ligne complète (helper `rgCompleteLine()` du test, `agora` faux) → `[]` ; puis, une valeur changée à la fois : civilité vide → `[['column' => 5, 'code' => '201', 'message' => 'Aucune valeur renseignée pour le champ Civilité.']]` ; code postal vide → contient `['column' => 17, 'code' => '307', 'message' => 'Aucune valeur renseignée pour le champ Code postal.']` ; `commune_known` faux → `['column' => 20, 'code' => '314', 'message' => 'Le code INSEE ne correspond pas au code postal et à la ville.']` ; `agora` vrai et NIR `1850578006084` avec clé `90` → `['column' => 3, 'code' => null, 'message' => 'Le NIR et sa clé ne sont pas valides.']`, et aucun message ne contient `1850578006084` ; `agora` faux, NIR vide → pas d'erreur 3/4 ; nom `Dupont2` → 204 ; né le 2012-01-10, action le 2026-09-01 → 214 « Stagiaire trop jeune : 15 ans au moins au début de l'action. » ; téléphone `06123` → 315 ; département `2A` → 322 ; type de prescripteur `3` et prescripteur vide → 323 ; type `1`, département `00` → valide ; `remuneration_open` et 54 vide → erreur colonne 54 ; 54 = `O` et 55 vide → erreur colonne 55 ; 29 = `?` → 327 ; colonne 2 vide → message de la conception.
- [ ] **Step 2 :** `T tests/Unit/RegionLineCheckTest.php` → échec.
- [ ] **Step 3 :** implémenter (tables de règles par colonne ; aucune requête).
- [ ] **Step 4 :** vert ; pint, phpstan.
- [ ] **Step 5 : commit** `feat(marches): checks of a Région import line`.

### Task 9 : Fiche Région (table, inscriptions concernées, pré-remplissage, RGPD)

**Files :**
- Create : `tms/database/migrations/2027_02_21_000006_create_region_entry_forms_table.php`, `tms/app/Modules/Marches/Region/RegionEntryForm.php`, `tms/app/Modules/Marches/Region/RegionEnrolments.php`, `tms/app/Modules/Marches/Region/AddressSplitter.php`, `tms/app/Modules/Marches/Region/RegionEntryForms.php`, `tms/app/Modules/Marches/Region/RegionPersonData.php`
- Modify : `tms/app/Modules/Marches/MarchesServiceProvider.php` (morph alias `region_entry_form` ; `ReferenceUsage` des 14 colonnes de liste ; `FicheLinks::registerAnonymisation|registerMerge|registerExport('marches.region_forms', …)`, export avec `[Permissions::VIEW]`), `tms/docs/data-dictionary.md`
- Test : `tms/tests/Feature/Marches/RegionEntryFormsTest.php`, `tms/tests/Unit/AddressSplitterTest.php`, `tms/tests/Feature/Marches/Support/region.php`

**Interfaces — Consumes :** `FundedEnrolments::forLots`, `SessionLookup::enrolmentPersons`, `Billing::fundingsOfDossier`, `FundingLinks::lotsOf`, `Trainees::identities`, `Trainees::updateProfile`, `EntryFacts::forEnrolments`, `InseeCommunes`, `PrescriberCodes::save`, `RegionLists` (via `reference_items`).
**Interfaces — Produces :**
- Table `region_entry_forms` (RLS, `Auditable`, toutes les colonnes libres dans `$auditPersonal`) : `id`, `tenant_id`, `enrolment_id` FK `enrolments` cascade **unique**, `person_id` FK `people` ; adresse `street_number` string(5), `street_extension_id`, `street_type_id`, `street_label` string(255), `address_complement` string(255), `address_mention` string(255), `postal_code` char(5), `city` string(100), `cedex` string(5), `insee_code` char(5) ; `other_info` string(255) ; `general_objective_id`, `professional_situation_id` ; `france_travail_registered` bool, `france_travail_registered_on` date, `france_travail_regional_id` string(15), `france_travail_national_id` string(15), `ale_code` string(15) ; `are_beneficiary`, `other_allowance_beneficiary`, `rsa_beneficiary`, `aah_beneficiary` bool ; `boe_id` ; `recent_school_leaver` bool ; `school_level_id`, `last_class_id`, `last_class_year` smallint, `certification_id`, `certification_level_id`, `certification_year` smallint ; `last_job_title` string(255), `socio_category_id`, `contract_type_id`, `contract_end_year` smallint, `contract_duration_id`, `professional_domain_id`, `public_category_id` ; `remunerated` bool, `remuneration_type_id` ; `social_protection_id` ; `saved_at`, `completed_at`, `exported_at` timestamptz ; `updated_by` ; horodatages. Les `*_id` : FK `reference_items` nullable ; tous les booléens **nullables, sans défaut**.
- `RegionEnrolments::forLots(list<string> $lotIds): array<string, array<string, array{lot_id: string, commitment_id: string, dossier_id: string, session_id: string, person_id: string, status: string}>>` — lots d'engagements `region_export` seulement, statuts `FundedEnrolments::ENTERED` ; `RegionEnrolments::ofDossier(string $dossierId): list<array{…même forme}>` ; `RegionEnrolments::find(string $dossierId, string $enrolmentId): ?array`.
- `AddressSplitter::split(?string $line1, ?string $line2, array $extensions, array $streetTypes): array{street_number: ?string, street_extension_id: ?string, street_type_id: ?string, street_label: ?string, address_complement: ?string}` — `$extensions`/`$streetTypes` : `array<id, libellé>` ; en tête : numéro (1 à 5 chiffres), extension (libellé, ou `b`/`t`/`q` collés au numéro), type (libellé sans accent ni casse, ou abréviation `av`, `bd`, `bld`, `ch`, `che`, `imp`, `pl`, `rte`, `all`, `sq`, `fg`, `qu`, `crs`), le reste en libellé ; `line2` en complément.
- `RegionEntryForms::open(array $enrolment): RegionEntryForm` — crée sous verrou la fiche d'une inscription concernée si absente, avec les **propositions** (jamais par-dessus une valeur) : adresse découpée de la personne, code postal, INSEE si le code postal n'a qu'une commune, ville si un seul nom (sinon celui de la personne s'il figure parmi les noms, casse et accents ignorés), situation et niveau d'après `meta.proposed_from`, objectif du lot, identifiant France Travail régional et BOE `RegionKeys::BOE_YES` si `rqth` (`EntryFacts`), catégorie de public clé `1` ; `saved_at` null.
- `RegionEntryForms::save(RegionEntryForm $form, array $data, User $by, bool $sensitive): RegionEntryForm` — clés présentes seulement ; listes = valeur active de **leur** liste ou celle déjà posée ; `boe_id` ignoré si `! $sensitive` ; clés d'identité (`birth_name`, `nationality`, `birth_country`, `birth_place`, `birth_insee_code`, `birth_date`, et `nir` seulement si `$sensitive`) transmises à `Trainees::updateProfile` ; `prescriber` (`prescriber_type_id`, `department`, `region_key`) crée le code de l'organisation prescriptrice **seulement s'il n'existe pas** (`PrescriberCodes::save`) ; couple code postal / INSEE / ville vérifié par `InseeCommunes::names` (« Cette ville ne correspond pas au code postal et au code INSEE. ») ; pose `saved_at` ; `completed_at` recalculé par `RegionLines` (Task 10). `RegionEntryForms::proposeAddress(RegionEntryForm $form): array` (même découpage, sans écrire).
- `RegionPersonData::anonymise(list<string> $personIds)` (supprime les fiches), `merge(string $type, string $keepId, string $dropId)` (repointe `person_id`), `export(string $personId): array{region_fiches: list<array>}` (libellés des listes, jamais le NIR).

- [ ] **Step 1 : tests rouges** — `AddressSplitterTest` : `'12 bis rue de la Paix'` → `12`, bis, rue, `de la Paix` ; `'3 bd Victor Hugo'` → `3`, null, boulevard, `Victor Hugo` ; `'7T AVENUE DES ÉTATS-UNIS'` → `7`, ter, avenue ; `'Lieu-dit La Forge'` → tout en libellé ; `'123456 rue X'` → numéro null, libellé entier ; `line2 = 'Bât. C'` → complément. `RegionEntryFormsTest` (support `region.php` : `rgSetUp()` = `mkSetUp()` + `RegionReferenceSeeder::run()` + communes de test par `pgsql_owner`, `rgFunded(array $names, array $commitment = [], array $lot = [])` sur le modèle de `cnFunded` avec `region_export` vrai) : engagement sans `region_export` → `forLots` vide ; inscrit, confirmé, abandon → concernés ; **liste d'attente et annulé → non concernés** (Review Focus 5) ; `open` deux fois → une fiche ; propositions (adresse `12 bis rue de la Paix`, code postal 44000 à une commune → INSEE et ville, situation « Salarié » → « Salariés », objectif du lot, catégorie « Sans objet », BOE « Oui » si RQTH) ; personne modifiée après `open` → la fiche garde sa copie ; `save` partiel garde le reste ; valeur d'une autre liste refusée ; BOE sans droit sensible ignoré ; `nir` sans droit ignoré, avec droit écrit sur la personne ; booléen absent reste null ; inscription retirée du lot → fiche gardée ; anonymisation → fiche supprimée ; fusion → `person_id` du gardé ; export RGPD : section `region_fiches`, sans NIR.
- [ ] **Step 2 :** `T tests/Unit/AddressSplitterTest.php tests/Feature/Marches/RegionEntryFormsTest.php` → échec.
- [ ] **Step 3 :** implémenter (migration selon `tms-new-table` ; `ReferenceUsage::register` pour `street_extension_id`, `street_type_id`, `general_objective_id`, `professional_situation_id`, `boe_id`, `school_level_id`, `last_class_id`, `certification_id`, `certification_level_id` (`RegionSchoolLevel`), `socio_category_id`, `contract_type_id`, `contract_duration_id`, `professional_domain_id`, `public_category_id`, `remuneration_type_id`, `social_protection_id`).
- [ ] **Step 4 :** verts + `T tests/Arch tests/Feature/Crm/Gdpr` verts ; pint, phpstan.
- [ ] **Step 5 :** dictionnaire (`region_entry_forms`).
- [ ] **Step 6 : commit** `feat(marches): Région entry form of an enrolment with its proposals`.

### Task 10 : Les 58 valeurs d'une ligne (`RegionLines`)

**Files :**
- Create : `tms/app/Modules/Marches/Region/RegionLines.php`
- Test : `tms/tests/Feature/Marches/RegionLinesTest.php`

**Interfaces — Consumes :** `RegionEnrolments`, `RegionEntryForm`, `Trainees::identities`, `Fiches::personLabels`, `Prescriptions::forEnrolments`, `PrescriberCodes::forOrganisations`, `SessionLookup::many`, `InseeCommunes::known`, `Countries`, `Nir`, `RegionLineCheck`.
**Interfaces — Produces :**
- `RegionLines::forLots(list<string> $lotIds): list<RegionLine>` et `RegionLines::forDossier(string $dossierId): list<RegionLine>` avec `RegionLine = array{enrolment_id: string, lot_id: string, commitment_id: string, dossier_id: string, person_id: string, name: string, form_id: ?string, values: array<int, string>, errors: list<array{column: int, code: ?string, message: string}>, complete: bool, exported_at: ?string}` — tri lot, nom ; requêtes en nombre fixe ; met à jour `completed_at` des fiches dont l'état a changé (une requête groupée).
- Règles de calcul : 1 = `region_contract_number` du lot sinon `reference` de l'engagement ; 2 = `region_action_number` du lien session / lot ; 3 = NIR (13), 4 = `Nir::key` ; 5 = `RegionKeys::CIVILITY` ; 7 = `birth_name` sinon `last_name` ; 9 = `birth_date` ; 10 = `Countries::nationalityKey` ; listes → `meta.region_key` (sans clé : `RegionKeys::UNKEYED`) ; 21-22 = `+33XXXXXXXXX` → `0XXXXXXXXX`, autre valeur telle quelle ; 25-27 = code de l'organisation prescriptrice (`Prescriptions`), sans prescription `1` / `00` / vide ; 28 = fiche sinon objectif du lot ; booléens `O` / `N` / vide ; dates `Y-m-d` ; 56 = `birth_country`, 57 = `birth_insee_code` (né hors de France : vide) ; contexte `agora` / `remuneration_open` du lot, `action_starts_on` = `starts_on` de la session, `commune_known` par `InseeCommunes::known` ; sans fiche : valeurs F vides (ligne incomplète). Jamais d'appel à `RegionEntryForms::open` (lecture seule).

- [ ] **Step 1 : tests rouges** — fiche complète (support `region.php` : `rgCompleteForm(RegionEntryForm $f)`) → `complete` vrai, `values[1]` = référence, `values[2]` = n° d'action, `values[5]` = `'2'` pour Mme, `values[10]` = `'1'`, `values[21]` = `'0612345678'` pour `+33612345678`, `values[25..27]` = `['1', '00', '']` sans prescription, avec prescription et code `['3', '44', 'P123']` ; sans n° d'action → erreur colonne 2 ; mobile `+4915112345678` → erreur 315 (Review Focus 2) ; `region_contract_number` du lot prioritaire ; `agora` vrai sans NIR → erreurs 3 et 4 ; valeur de liste sans `region_key` → code « hors référentiel » ; abandon → ligne présente ; liste d'attente → absente ; `completed_at` posé quand complète, remis à null quand une donnée manque ; requêtes : 2 puis 6 stagiaires (2 lots) → même nombre (journal de requêtes autour de `RegionLines::forLots`, même principe que `qbQueries` du skill `tms-query-budget`).
- [ ] **Step 2 :** `T tests/Feature/Marches/RegionLinesTest.php` → échec.
- [ ] **Step 3 :** implémenter (lectures groupées seulement).
- [ ] **Step 4 :** vert ; pint, phpstan.
- [ ] **Step 5 : commit** `feat(marches): Région import line values computed in batch`.

### Task 11 : Écrans de la fiche Région (dossier, engagement)

**Files :**
- Create : `tms/app/Modules/Marches/Region/RegionAccess.php`, `tms/app/Modules/Marches/Http/RegionFormController.php`, `tms/app/Modules/Marches/Blocks/RegionDossierBlock.php`, `tms/resources/js/components/marches/region-entry-form-dialog.tsx`, `tms/resources/js/components/marches/region-dossier-block.tsx`, `tms/resources/js/components/marches/region-lot-trainees.tsx`
- Modify : `tms/routes/marches.php`, `tms/app/Modules/Marches/MarchesServiceProvider.php` (`DossierBlocks::register('marches.region', …, 6)`), `tms/app/Modules/Marches/Http/CommitmentController.php` (`lots[].region` de `show`), `tms/resources/js/components/dossier-blocks.tsx`, `tms/resources/js/pages/marches/show.tsx`, `tms/CHANGELOG.md`
- Test : `tms/tests/Feature/Marches/RegionFormPagesTest.php`

**Interfaces — Consumes :** `RegionEnrolments::find|ofDossier`, `RegionEntryForms::open|save|proposeAddress`, `RegionLines`, `Trainees::identities`, `EntryFacts`, `InseeCommunes::communesOf`, `SessionLookup::canUpdateDossier`, `MarchesVisibility::allows`.
**Interfaces — Produces :**
- `RegionAccess::SENSITIVE = 'admissions.sensitive.view'` ; `RegionAccess::can(User $user, array $enrolment, bool $write): bool` (règle des droits des Global Constraints).
- Routes (groupe `auth`, droits vérifiés dans le contrôleur, 404 hors droit) : `GET marches/dossiers/{dossierId}/region-forms/{enrolmentId}` (JSON), `PUT` même chemin (redirection arrière, erreurs de validation), `POST …/address-proposal` (JSON), `GET marches/region/communes?postal_code=` (JSON `list<{insee_code, name}>`, 5 chiffres sinon `[]`).
- JSON de la fiche : `{form: {…champs F, saved: bool}, identity: {civility, last_name, first_name, birth_name, birth_date, nationality, birth_country, birth_place, birth_insee_code, nir: ?string (clair si sensible, sinon null), nir_masked: ?string (sensible), nir_state: 'renseigné'|'à renseigner', nir_proposed: ?string (sensible et NIR vide), email, mobile, phone, person_url}, boe: {id: ?string} | {state: 'renseigné'|'à renseigner'}, prescriber: {label: ?string, organisation_id: ?string, code: ?{…}, department_proposed: ?string}, options: {<liste>: list<{id, label}>, countries: list<{code, label}>}, communes: list<{insee_code, name}>, errors: list<{column, code, message}>, can: {update: bool, sensitive: bool}}`.
- Bloc de dossier `marches.region` (titre « Fiche Région ») : lignes `{id, title: nom, badge: 'Fiche Région complète' | 'N champs manquants', …}` et composant `marches.region` (props `{dossier_id, enrolments: list<{enrolment_id, name, complete, missing}>, can_update}`) ; `null` sans stagiaire concerné ou sans droit.
- `show` : `lots[].region = list<{enrolment_id, dossier_id, name, complete, missing: int, messages: list<string>, exported_at: ?string}>` seulement si `region_export` (jamais `values`).

- [ ] **Step 1 : tests rouges** — `GET` fiche avec `marches.view` dans le périmètre → 200 et fiche créée avec ses propositions ; hors périmètre et sans droit dossier → 404 ; `sessions.dossiers.update` seul → 200 et `PUT` 302 ; `marches.view` seul → `PUT` 403 ; `nir` en clair seulement avec `admissions.sensitive.view`, sinon `nir` null et `nir_state` ; `boe` id seulement avec le droit ; `nir_proposed` = NIR du champ personnalisé de la candidature (droit sensible, NIR de la personne vide) ; `PUT` adresse avec ville hors couple → erreur ; `communes?postal_code=44000` → liste ; **le JSON de la page engagement et les props du dossier ne contiennent pas le NIR** (Review Focus 4) ; bloc : un stagiaire complet, un à « N champs manquants » ; page engagement : `lots[0].region` de 2 lignes ; requêtes de la page engagement et du dossier : 2 puis 6 stagiaires → même nombre.
- [ ] **Step 2 :** `T tests/Feature/Marches/RegionFormPagesTest.php` → échec.
- [ ] **Step 3 :** implémenter contrôleur, bloc, props ; écran : fenêtre défilante (sections Identité — lecture, lien « Modifier sur la fiche personne », NIR masqué ou à saisir —, Adresse — bouton « Reprendre l'adresse de la fiche personne », ville choisie parmi les communes du code postal —, Prescription, Situation, France Travail et allocations, Scolarité, Dernier emploi, Rémunération), champs proposés marqués « proposé » tant que `saved` est faux, liste des manques en tête ; sur la page engagement, sous chaque lot d'un engagement `region_export`, la liste des stagiaires avec leur état et un bouton qui ouvre la même fenêtre. Design system (`DESIGN.md`), composants shadcn existants.
- [ ] **Step 4 :** vert + `T tests/Feature/Marches/CommitmentPagesTest.php tests/Feature/Marches/BlocksTest.php tests/Feature/Documents/DossierPageQueriesTest.php` verts ; pint, phpstan, front.
- [ ] **Step 5 :** CHANGELOG « Ajouté » : fiche Région d'un stagiaire (dossier et engagement).
- [ ] **Step 6 : commit** `feat(marches): Région entry form screens on the dossier and the commitment`.

## Étape 4 — Export et marquage « exporté »

### Task 12 : Fichier d'import Région

**Files :**
- Create : `tms/app/Modules/Marches/Region/RegionFile.php`, `tms/app/Modules/Marches/Http/RegionImportController.php`, `tms/resources/js/components/marches/region-export-dialog.tsx`
- Modify : `tms/routes/marches.php`, `tms/resources/js/pages/marches/show.tsx`, `tms/docs/marches.md` (§ 14 « Fiche Région et fichier d'import (M6b) »), `tms/docs/admin.md` (§ 28), `tms/docs/data-dictionary.md`, `tms/resources/guide/marches/gerer.md`, `tms/app/Modules/Marches/CLAUDE.md` (puce « Export Région (M6b) », « Suite » mise à jour), `tms/CHANGELOG.md`
- Test : `tms/tests/Feature/Marches/RegionImportExportTest.php`

**Interfaces — Consumes :** `RegionLines::forLots`, `RegionLineCheck`, `CommitmentController::manageable`, `AuditRecorder`.
**Interfaces — Produces :**
- `RegionFile::HEADER` (Global Constraints) ; `RegionFile::write(list<RegionLine> $lines): string` — octets Windows-1252 : en-tête + une ligne par `RegionLine` (complètes seulement, le filtrage est fait par l'appelant), cellules nettoyées (`[;\r\n]` → espace), aucun guillemet, CRLF, sans BOM ; conversion `mb_convert_encoding(…, 'Windows-1252', 'UTF-8')`, un caractère non représentable remplacé par `Str::ascii` de ce caractère.
- `GET marches/{commitment}/import-region.csv?lot=<id>&new=1` → `RegionImportController::download` (`marches.manage` + périmètre, 403 ; lot d'un autre engagement → 404 ; engagement sans `region_export` → 404) : lignes complètes du lot (ou de tous les lots sans `lot`), sans les déjà exportées si `new=1` (défaut coché à l'écran) ; aucune ligne → 422 « Aucun stagiaire complet à exporter. » ; pose `exported_at` (maintenant) sur les fiches écrites ; audit `marches.region.exported` sujet = engagement, `['lot_id' => ?string, 'rows' => int]` ; `Content-Type: text/csv; charset=windows-1252`, `Cache-Control: private, no-store`, jamais stocké.
- `DELETE marches/{commitment}/region-forms/{enrolmentId}/exported` → `RegionImportController::unmark` (mêmes droits) : `exported_at` null, audit `marches.region.unmarked`.
- Fenêtre « Fichier d'import Région » (lot et engagement) : complets / incomplets (depuis `lots[].region`), case « Seulement ceux jamais exportés » cochée, liste des incomplets avec leurs manques et le lien qui ouvre leur fiche, bouton de téléchargement ; « Marquer comme non exporté » sur une ligne exportée.

- [ ] **Step 1 : tests rouges** — 3 stagiaires dont 2 complets → fichier de 3 lignes (en-tête + 2), nom `import_stagiaires_2026-for-012_<aaaammjj>.csv` ; `mb_convert_encoding($body, 'UTF-8', 'Windows-1252')` : première ligne = `implode(';', RegionFile::HEADER)` ; octets : pas de `"\xEF\xBB\xBF"`, `"\r\n"` en fin de ligne, `Clé NIR` suivi de `"\xA0"` ; chaque ligne a 58 cellules ; aucune `"` ; nom `Du;pont` et libellé de voie avec saut de ligne → `Du pont`, 58 cellules ; prénom « Łukasz » → `Lukasz` (Review Focus 3) ; `exported_at` posé ; second appel `new=1` → 422 ; `new=0` → 2 lignes ; `unmark` puis `new=1` → 1 ligne ; audit sans nom ni NIR ; lecteur → 403 ; hors périmètre → 404 ; engagement sans `region_export` → 404 ; requêtes : 2 puis 6 stagiaires → même nombre.
- [ ] **Step 2 :** `T tests/Feature/Marches/RegionImportExportTest.php` → échec.
- [ ] **Step 3 :** implémenter `RegionFile`, le contrôleur, les routes (groupe `marches.view`, gestion vérifiée dans le contrôleur, avant `{commitment}` générique), la fenêtre et le bouton « Fichier d'import Région » sur chaque lot et sur l'engagement.
- [ ] **Step 4 :** vert + `T tests/Feature/Marches tests/Arch` (dossier du module, ciblé) verts ; pint, phpstan, front lint/types/build.
- [ ] **Step 5 :** documentation : `docs/marches.md` § 14 (activer l'export, n° d'action, codes prescripteurs, remplir la fiche, ce que veut dire « complète », télécharger, renvoyer une ligne rejetée, points ouverts de la conception § 9), `admin.md` § 28 (communes INSEE rechargées par `migrate.sh`), guide `gerer.md`, dictionnaire (`exported_at`), `Marches/CLAUDE.md`, CHANGELOG « Ajouté » : fichier d'import Région.
- [ ] **Step 6 : commit** `feat(marches): Région trainee import file with exported marks`.

---

## Rulings (écarts ou précisions par rapport à la conception, à relire)

1. **Nationalité et pays de naissance stockés en code ISO numérique (`char(3)`)**, pas alpha-2 : la seule liste disponible (onglet « Pays de naissance », 191 pays) donne le code numérique et le nom français, et c'est la valeur exportée ; aucune liste alpha-2 n'existe dans l'application (`Core\Geo\Countries` lit `database/data/countries.json`).
2. **BOE : 4 valeurs** (l'XLS ajoute « En cours de reconnaissance » aux 3 de la conception) ; l'XLS fait foi.
3. **Libellés de l'XLS** : « terre-plein » en double (clés 57 et 60) → la clé 57 seule ; « Sans informations » sans clé (type de contrat) écarté. Code d'une valeur = `r<clé Région>`.
4. **Communes INSEE** : le CSV n'a pas de couple unique (plusieurs noms par couple, 3 183 doublons, zéros perdus) → clé primaire (`postal_code`, `insee_code`, `name`) et chargeur qui complète les codes ; la ville est choisie parmi les noms du couple. Table en lecture seule pour `tms_app` : la commande tourne avec les identifiants propriétaire dans `migrate.sh` ; les tests écrivent par `pgsql_owner`.
5. **Clés Région lues dans `meta.region_key`** (règle 7 respectée) : « Aucun » prescripteur, « Sans objet » et BOE « Oui » = clé `1`, constantes `RegionKeys`, sans drapeau `meta` de plus.
6. **NIR sur la fiche personne du CRM : « renseigné » seulement**, jamais masqué ni clair (le CRM ne teste pas un droit d'Admissions) ; idem export RGPD. Le NIR du champ personnalisé est **proposé** dans la fiche (droit sensible), jamais copié sans enregistrement.
7. **Bloc du dossier** : un bloc séparé `marches.region` (section) plutôt que des lignes dans le champ « Marché / lot » (`placement: 'info'`, une seule valeur), et visible aussi pour `sessions.dossiers.update` sans `marches.view`.
8. **Bloc « Région » de l'organisation** : `FicheBlocks` n'a pas de composant interactif → ligne + action vers une petite page Marches (`marches/prescriber`), sans toucher au CRM.
9. **Inscriptions concernées** : statuts `enrolled`, `confirmed`, `abandoned` (entrés dans l'action) ; liste d'attente et annulés exclus.
10. **Département du prescripteur** : la conception admet `2A`/`2B`, le contrôle 322 d'Atexo exige 2 chiffres → saisie admise, ligne bloquée (322) : à confirmer avec la Région si un prescripteur corse se présente.
11. **Messages** : codes Atexo, textes français d'Octopus (fautes du PDF corrigées) ; contrôles sans code (NIR, type de voie, courriel absent…) → `code` null.
12. **Identifiants France Travail** : 15 caractères au plus (contrôle 331), pour les colonnes 32 et 33.
