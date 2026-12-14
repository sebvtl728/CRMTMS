# Marchés M6b : fiche Région et export d'import stagiaires — conception

Date : 2026-12-14. Statut : **approche B choisie par l'utilisateur le 2026-12-14** ; relue par un constructeur (réponses intégrées, choix de conception marqués « *(choix)* ») ; **validée par l'utilisateur le 2026-12-14**.

Cadrage : `2026-12-10-region-marches-publics-cadrage.md` (§ M6). Incréments précédents : M1 à M5, M6a (`2026-12-12-marches-m6-bilans-design.md`).

Sources (fournies par l'utilisateur, dans `~/Downloads/`, non versionnées) :
- `SEM_SFD_Import_Stagiaires_v2.1.pdf` : spécification Atexo « LOCAL TRUST FORPRO SEM v3 – Import des données stagiaires » (juin 2021) : format, contrôles et codes retour.
- `Format_Import_Stagiaire_Generer (2).xls` : onglet « Format Import Stag v1.1 » (**58 colonnes, fait foi**) et un onglet par référentiel (« Clé d'échange | Valeur »).
- `Referentiel_INSEE_CODE_POSTAL.csv` : `CODE_INSEE;NOM_COMMUNE;CODE_POSTAL`, 72 780 lignes.

## 1. Intention

Les stagiaires des marchés de la Région doivent être déclarés sur l'Extranet de la Région (LOCAL TRUST FORPRO SEM, Atexo). Aujourd'hui, on les ressaisit un par un. La plateforme accepte un fichier CSV d'import de 58 colonnes. Elle refuse toute la ligne à la moindre valeur absente ou hors référentiel, et renvoie un rapport par e-mail.

M6b fait deux choses :
1. Recueillir dans Octopus les données que la Région demande et qu'on ne recueille pas encore (environ 30 colonnes absentes, 15 partielles).
2. Produire le fichier d'import d'un engagement, **sans rejet** : chaque ligne est contrôlée avant l'export, avec les mêmes règles que la plateforme.

**Succès** : pour un lot Région, le responsable ouvre la liste des stagiaires financés. Il voit pour chacun « Fiche Région complète » ou ce qui manque. Il complète, puis télécharge un CSV que la plateforme importe avec 0 rejet.

## 2. Décisions de l'utilisateur (2026-12-14)

| Question | Réponse |
|---|---|
| Recueillir les données absentes ? | **Oui, toutes**, dans l'application. |
| Où les recueillir ? | **Approche B** : une « fiche Région » par stagiaire financé par un marché Région. Les données d'identité qui servent partout vont sur la fiche personne ; la situation à l'entrée va dans la fiche Région. Les autres stagiaires ne voient rien de nouveau. |
| Qui remplit la fiche ? | Non tranché par l'utilisateur. **Choix proposé** : l'équipe (entretien d'entrée) en M6b. Le lien pour que le stagiaire la remplisse lui-même est un incrément suivant (§ 8). |

## 3. Approches considérées

- **A — répartir dans l'existant** (écartée) : identité sur la personne, situation d'entrée sur la candidature, listes Région en référentiels. La candidature de tous les candidats (CPF, intra…) s'alourdirait d'une trentaine de champs inutiles pour eux.
- **B — fiche Région par inscription financée par un lot Région (retenue)** : identité stable sur la personne (CRM), situation d'entrée dans une table du module Marches, liée à l'inscription. Pré-remplie depuis ce qui existe. N'apparaît que pour un engagement marqué « Export plateforme Région ».
- **C — champs personnalisés** (écartée) : ni chiffrement du NIR, ni contrôle, ni correspondance avec les codes de la Région.

## 4. Correspondance des 58 colonnes

Légende des sources : **P** fiche personne (CRM), **F** fiche Région (nouvelle, par inscription), **E** engagement / lot / session (Marches), **C** candidature (prescription M5), **D** déduit à l'export.

| N° | Colonne (XLS v1.1) | Source | Obligatoire | Remarque |
|---|---|---|---|---|
| 1 | N° contrat / convention | E `public_commitments.reference` | O | Déjà là. Peut être surchargé par lot (§ 5.3). |
| 2 | Numéro action | E nouveau, par session rattachée au lot | O | Fourni par la Région pour chaque action. Session non rattachée au lot ou sans n° : ligne incomplète, « Rattachez la session au lot et saisissez son n° d'action Région. » *(choix)* |
| 3 | NIR / NIA | P nouveau, chiffré | O si lot « AGORA » (§ 5.3) | 13 caractères (Corse : 2A/2B). |
| 4 | Clé NIR | D | O si lot « AGORA » | Calculée depuis le NIR (97 − NIR mod 97) ; le NIR saisi peut comprendre la clé (15 caractères), elle est alors vérifiée. |
| 5 | Civilité | P `civility` | O hors AGORA | `M.` → 1, `Mme` → 2 (correspondance de format, pas un référentiel). |
| 6 | Nom d'usage | P `last_name` | O hors AGORA | |
| 7 | Nom de naissance | P nouveau `birth_name` | O si Madame ou lot « AGORA » | Vide = nom d'usage à l'export. |
| 8 | Prénom | P | O hors AGORA | Sans chiffres. |
| 9 | Date de naissance | P | O hors AGORA | `aaaa-mm-jj`. Âge 15 à 100 ans au début de l'action (paramètres Région, valeurs par défaut). |
| 10 | Nationalité | P nouveau `nationality` (ISO alpha-2) | O | Export : FR → 1, pays de l'UE → 2, autre → 3. |
| 11 | Adresse – N° voie | F | F | Numérique, 5 au plus. |
| 12 | Adresse – Extension voie | F → référentiel | F | bis/ter/quater… |
| 13 | Adresse – Type de voie | F → référentiel | O | 63 valeurs (allée, avenue, rue…). |
| 14 | Adresse – Libellé de la voie | F | O | 255 au plus. |
| 15 | Entrée, immeuble, bâtiment… | F | F | |
| 16 | Mention spéciale (BP, CS…) | F | F | |
| 17 | Code postal | F (proposé depuis la personne) | O | 5 chiffres. |
| 18 | Ville | F, d'après le référentiel INSEE | O | Écrite depuis le référentiel INSEE (couple code postal / INSEE). |
| 19 | Cedex | F | F | 5 chiffres au plus. |
| 20 | Code INSEE | F → référentiel INSEE | O | Couple code postal / INSEE contrôlé. Proposé d'après le code postal. |
| 21 | Téléphone portable | P `mobile` | O | 10 chiffres. |
| 22 | Téléphone fixe | P `phone` | F | |
| 23 | Courriel | P `email` | O | |
| 24 | Autres informations | F | F | 255 au plus. |
| 25 | Type de prescripteur | C prescripteur → code Région de l'organisation (§ 5.4) | O | « Aucun » si pas de prescripteur. |
| 26 | Département du prescripteur | idem | O | « 00 » si aucun. |
| 27 | Prescripteur | idem | O si paramètre Région | Clé de la liste Région des prescripteurs (**liste à obtenir**, § 9). |
| 28 | Objectif général | E lot (défaut) ou F | O | Référentiel, 10 valeurs. Le même pour tout le lot dans la plupart des cas. |
| 29 | Situation professionnelle | F → référentiel | O | Proposée d'après `people.professional_situation_id` (table de correspondance du référentiel, `meta`). |
| 30 | Inscrit à France Travail (O/N) | F | O | |
| 31 | Date d'inscription à France Travail | F | F | |
| 32 | Identifiant France Travail régional | F | F | Proposé depuis `candidatures.france_travail_id`. |
| 33 | Identifiant France Travail national | F | F | |
| 34 | Code identifiant ALE | F | F | 15 au plus. |
| 35 | Bénéficiaire de l'ARE (O/N) | F | O | |
| 36 | Bénéficiaire autre allocation (O/N) | F | O | |
| 37 | Bénéficiaire du RSA (O/N) | F | O | |
| 38 | Bénéficiaire de l'AAH (O/N) | F | O | |
| 39 | Obligation d'emploi (BOE) | F → référentiel (Oui / Non / Non connu) | O | Donnée sensible (§ 6). Proposée « Oui » si `candidatures.rqth`. |
| 40 | Sortant scolaire (moins d'un an) (O/N) | F | O | |
| 41 | Niveau de fin de scolarité | F → référentiel | O | 10 valeurs. |
| 42 | Dernière classe suivie | F → référentiel | O | 7 valeurs. |
| 43 | Année de la dernière classe suivie | F | F | `aaaa`. |
| 44 | Certification la plus élevée obtenue | F → référentiel | O | 71 valeurs. |
| 45 | Niveau de cette certification | F → référentiel | O | 10 valeurs (même liste que 41). |
| 46 | Année d'obtention | F | F | `aaaa`. |
| 47 | Intitulé du dernier emploi occupé | F | F | 255 au plus. |
| 48 | CSP du dernier emploi | F → référentiel | O | 9 valeurs. |
| 49 | Type de contrat de travail | F → référentiel | F | 11 valeurs. |
| 50 | Année de fin de contrat | F | F | `aaaa`. |
| 51 | Durée du dernier contrat | F → référentiel | F | 5 valeurs. |
| 52 | Domaine professionnel (plus longue expérience) | F → référentiel | F | 22 valeurs. |
| 53 | Catégorie de public | F → référentiel | F | 1 valeur fournie (« Sans objet ») : défaut. |
| 54 | Bénéficie d'une rémunération (O/N) | F | O si lot « ouvert à rémunération » | |
| 55 | Type de rémunération | F → référentiel | O si 54 = O | 4 valeurs. |
| 56 | Pays de naissance | P nouveau `birth_country` (ISO alpha-2) | à confirmer | Export : code ISO 3166 numérique sur 3 chiffres (la liste Région, ex. `004` Afghanistan, est ce code). |
| 57 | Commune de naissance | P nouveau `birth_insee_code` + `birth_place` | à confirmer | Format attendu non documenté : **code INSEE par défaut**, à confirmer (§ 9). Né à l'étranger : vide. |
| 58 | Régime de protection sociale | F → référentiel | à confirmer | Régime général / MSA. |

Le PDF (2021, 47 séparateurs) ne décrit pas les colonnes 32, 33, 56, 57 et 58, ajoutées depuis. Pour elles, le contrôle d'Octopus se limite au format ; elles sont traitées comme facultatives tant que l'utilisateur ne confirme pas le contraire.

## 5. Conception

### 5.1 Fiche personne (CRM)

Nouvelles colonnes sur `people` (CRM, `Crm\Public\Trainees::PROFILE_FIELDS` étendu) :
- `birth_name` (texte, 255), `nationality` (char(2) ISO, nullable), `birth_country` (char(2) ISO, nullable), `birth_place` (texte, nom de la commune), `birth_insee_code` (char(5), nullable).
- `nir` (texte, **cast `encrypted`**, nullable) : jamais dans les props Inertia en clair hors formulaire d'édition de la fiche Région, et seulement avec `admissions.sensitive.view` sur « Tout » *(choix : même droit que le NIR des champs personnalisés et la RQTH)* ; affiché masqué (`2 85 ** ** *** *** 12` : sexe, année, clé) ; dans `$auditPersonal` ; validation format (13 caractères, 2A/2B admis) et clé (si 15 caractères). Pas d'index ni de recherche sur le NIR.
- **Saisie depuis la fiche Région** *(choix)* : la personne qui fait l'entretien complète tout au même endroit. La fiche Région écrit ces champs par `Crm\Public\Trainees::updateProfile` (liste `PROFILE_FIELDS` étendue), sous les droits de la fiche Région (§ 5.8), sans exiger `crm.fiches.update`.
- Sur la fiche personne du CRM, ces champs n'apparaissent **que s'ils sont remplis** (section « Identité administrative », lecture) : un stagiaire hors marché Région ne voit rien de nouveau, et le CRM ne dépend pas de Marches.
- **NIR déjà saisi** : l'application a un type de champ personnalisé de candidature `nir` (`CustomFieldType::Nir`, non chiffré, protégé par `admissions.sensitive.view`). La fiche Région le **propose** comme valeur initiale (par le registre de candidature, § 5.5) ; il n'est ni déplacé ni supprimé en M6b. Retirer ce type de champ ou migrer ses valeurs est un non-objectif.
- Pays et nationalité : liste des pays ISO 3166 (norme, pas une liste métier : fichier statique `config` ou classe, avec code numérique pour l'export et appartenance à l'UE). Pas un référentiel par organisme.

### 5.2 Référentiels Région (par organisme)

Chaque liste fermée de la Région devient un **référentiel de l'organisme** (`reference_items`), le code de la Région rangé dans `meta.region_key` (règle 7 : on stocke l'id de la valeur, jamais son code ; le comportement lit `meta`). Listes nouvelles, préfixe `region_` :

`region_street_extension`, `region_street_type`, `region_general_objective`, `region_professional_situation`, `region_boe`, `region_school_level` (sert aux colonnes 41 et 45), `region_last_class`, `region_certification`, `region_socio_category`, `region_contract_type`, `region_contract_duration`, `region_professional_domain`, `region_public_category`, `region_remuneration_type`, `region_social_protection`, `region_prescriber_type`.

- Livrées remplies, valeurs et clés recopiées de l'XLS v1.1 (seeder `RegionReferenceSeeder`, comme `CapFormationReferenceSeeder`), pour tout organisme qui active le module Marchés.
- L'organisme peut renommer, masquer ou ajouter une valeur (ex. nouvelle clé fournie par la Région) ; une valeur utilisée ne se supprime pas (`ReferenceUsage::register`).
- `region_professional_situation` porte en plus `meta.proposed_from` (ids de `professional_situation`) pour pré-remplir la colonne 29 ; idem `region_school_level` depuis `education_level`.
- Libellés affichés sans les préfixes « 4 - », « - - » de l'XLS (nettoyés au chargement), clés intactes.

### 5.3 Engagement, lot, session (Marches)

- `public_commitments.region_export` (booléen, défaut faux) : « Export plateforme Région ». Seul un engagement coché montre les fiches Région et l'export.
- `commitment_lots.region_agora` (booléen, **défaut vrai** *(choix : « dans la grande majorité des cas, les actions sont interfacées avec AGORA », notice § 2.2)*) : « Action interfacée AGORA ». Vrai : NIR, clé et nom de naissance exigés. Faux : civilité, nom, prénom et date de naissance suffisent (Octopus les exige toujours).
- `commitment_lots` : `region_contract_number` (texte, nullable : surcharge du n° de l'engagement si la Région a une convention par lot), `region_general_objective_id` (référentiel, défaut des fiches), `region_remuneration_open` (booléen : « action ouverte à rémunération », rend 54 obligatoire).
- `commitment_session_links.region_action_number` (texte, 50, nullable) : « N° d'action Région » de la session sur ce lot. Saisi dans le bloc Marchés de la session.

### 5.4 Prescripteurs

La Région identifie un prescripteur par le triplet type / département / clé dans **sa** liste. Table nouvelle `region_prescriber_codes` (Marches) : `organisation_id` (unique), `prescriber_type_id` (référentiel `region_prescriber_type`), `department` (char(2), proposé depuis le code postal de l'organisation ; « 2A »/« 2B » admis), `region_key` (texte, nullable).
- Saisi dans un bloc « Région » de la fiche organisation (`FicheBlocks`, comme « marches.funder »), visible pour une organisation dont un type porte `meta.prescriber = true` *(choix, règle 7 : le libellé n'est jamais testé ; migration qui pose ce `meta` sur la valeur « Prescripteur » livrée de `organisation_type`)*, ou qui a déjà un code. Le département se saisit aussi depuis la fiche Région si le code manque.
- Export : stagiaire sans prescripteur → type « Aucun », département « 00 », prescripteur vide.

### 5.5 Fiche Région (Marches)

Table nouvelle `region_entry_forms` : une ligne par **inscription** (`enrolment_id` unique, `person_id` pour le RGPD), avec les colonnes F du § 4 (ids de référentiels, booléens O/N **nullables** : vide = non renseigné, jamais « Non » par défaut), `completed_at` (dernière fois où la fiche était complète), `exported_at` (§ 5.7), horodatages, `updated_by`.

- **Quand elle existe** : pour une inscription couverte par un financement rattaché à un lot d'un engagement `region_export` (définition des places : `FundedEnrolments`). Créée à la première ouverture ; une inscription retirée du lot garde sa fiche (pas de perte de saisie).
- **Où** : sur la page dossier, le bloc « marches.dossier » montre pour chaque stagiaire concerné « Fiche Région : complète » ou « 7 champs manquants » et un bouton qui ouvre la fiche (fenêtre défilante, sections Adresse, Prescription, Situation, France Travail et allocations, Scolarité, Dernier emploi, Rémunération). Sur la page engagement, chaque lot liste ses stagiaires avec le même état.
- **Adresse** *(choix)* : la fiche Région garde **sa propre copie** de l'adresse à l'entrée (n°, extension, type et libellé de voie, complément, mention, code postal, INSEE, ville, Cedex). L'export lit la copie seulement : le couple code postal / INSEE reste cohérent, et l'adresse est celle de l'entrée dans l'action. Un bouton « Reprendre l'adresse de la fiche personne » recalcule la proposition. Rien n'est réécrit sur la personne.
- **Pré-remplissage** (à la création, jamais par-dessus une saisie) : adresse découpée depuis `address_line1` (n°, extension, type de voie reconnus en tête ; le reste en libellé ; `address_line2` en complément), INSEE si le code postal n'a qu'une commune, situation et niveau depuis la personne (`meta.proposed_from`), identifiant France Travail, BOE (`rqth`) et NIR de champ personnalisé depuis la candidature (registre `Sessions\Public\Prescriptions` étendu, ou registre voisin du même modèle, alimenté par Admissions), objectif depuis le lot, catégorie de public « Sans objet ». Les champs pré-remplis s'affichent comme proposés jusqu'au premier enregistrement.
- **Identité** : la fiche montre en tête les champs P (nom de naissance, NIR masqué, nationalité, naissance, téléphone, courriel) avec un lien « Modifier sur la fiche personne » ; ce qui manque y est listé.
- **Validation** : `RegionLineCheck` (pur, testable) applique les contrôles du PDF § 2.6.1 aux 58 valeurs calculées et rend une liste `{colonne, code retour Atexo, message français}`. La fiche s'enregistre même incomplète ; l'état « complète » = aucune erreur bloquante.

### 5.6 Référentiel INSEE

Table globale `insee_communes` (`insee_code`, `name`, `postal_code` ; clé primaire composite), **hors tenant** : donnée publique nationale, identique pour tous. Ajoutée à `config('tms.tenancy.unscoped_tables')`, lecture seule pour `tms_app`. Chargée par une commande `tms:region:load-communes <fichier>` (idempotente, remplace tout) depuis le CSV de la Région ; le fichier, public, est versionné dans `tms/database/data/insee_communes.csv` (UTF-8) et chargé à l'installation et par `ops/migrate.sh`.

### 5.7 Export

- Bouton « Fichier d'import Région » sur un lot (et sur l'engagement : tous ses lots), droit `marches.manage` dans le périmètre.
- Fenêtre : nombre de stagiaires complets / incomplets ; case « seulement ceux jamais exportés » (cochée par défaut : la plateforme **ne fait que créer**, elle refuse un stagiaire déjà présent sur l'action, contrôle 216) ; liste des incomplets avec ce qui manque, lien vers leur fiche.
- Le fichier ne contient **que les lignes complètes**. Nom : `import_stagiaires_<n° engagement>_<aaaammjj>.csv`.
- Format : en-tête = intitulés exacts de l'XLS v1.1 ; séparateur `;` ; **aucun guillemet** (un `;` ou un saut de ligne dans une valeur est remplacé par une espace) ; encodage **Windows-1252** (fichier modèle reçu en Latin-1), fins de ligne CRLF, sans BOM ; dates `aaaa-mm-jj` ; O/N ; clés des référentiels. Pas de neutralisation de formules (`XlsxExporter::neutralise` ne s'applique pas : le fichier n'est pas destiné à un tableur, et un `=` initial n'existe dans aucune colonne contrôlée).
- Après le téléchargement, `exported_at` est posé sur les fiches exportées ; « Marquer comme non exporté » permet de renvoyer une ligne rejetée. Audit `marches.region.exported` (nombre de lignes, jamais de donnée personnelle).

### 5.8 Droits

- Fiche Région : lecture `marches.view`, écriture `marches.manage`, dans le périmètre de l'engagement ; ou `sessions.dossiers.update` sur le dossier (le chargé d'accueil qui fait l'entretien) : nouvelle méthode `Sessions\Public\SessionLookup::canUpdateDossier`. Hors périmètre : 404. L'écriture couvre aussi les champs d'identité de la personne (§ 5.1).
- BOE (colonne 39) : visible et modifiable seulement avec `admissions.sensitive.view` sur « Tout », comme la RQTH ; sinon la fiche le montre « renseigné » / « à renseigner » et l'export reste possible.
- NIR : saisie et affichage complet seulement dans la fiche Région, avec `admissions.sensitive.view` sur « Tout » ; partout ailleurs masqué (sans ce droit : « renseigné » / « à renseigner »).

## 6. RGPD et sécurité

- NIR chiffré (cast `encrypted`, clé applicative), jamais journalisé, jamais dans l'audit, jamais dans les props hors édition, jamais dans les exports CSV d'Octopus autres que ce fichier.
- `region_entry_forms` et les nouveaux champs de `people` : branchés sur l'anonymisation (`FicheLinks`) et sur l'export RGPD de la personne (`region_fiches`), effacés avec elle.
- Le fichier produit contient des données sensibles : servi en téléchargement direct, jamais stocké.

## 7. Objectifs, non-objectifs, anti-objectifs

**Objectifs** : recueillir les 58 données ; zéro rejet à l'import d'un fichier produit par Octopus ; aucune double saisie de ce qui existe déjà ; rien de nouveau pour un stagiaire hors marché Région.

**Non-objectifs (incréments suivants)** :
- Lien envoyé au stagiaire pour remplir sa fiche lui-même (sur le modèle des livrets).
- Dépôt automatique sur l'Extranet (aucune API connue).
- Lecture du rapport d'intégration de la Région (e-mail `_OK.txt` / `_KO.txt`) pour marquer les lignes rejetées.
- Retirer le type de champ personnalisé `nir` ou migrer ses valeurs vers `people.nir`.
- Contrôles qui dépendent de données de la plateforme : vérification du NIR dans AGORA, effectif maximal de l'action (401), effectif rémunérable (900).
- Données FSE de la spécification 2021 (« Saisie des données FSE », « parent né à l'étranger », « sans domicile ») : absentes de l'XLS v1.1, donc non recueillies.

**Anti-objectifs** : un formulaire de candidature alourdi pour tous ; un NIR lisible en clair hors de l'écran d'édition ; un fichier qui part avec des lignes incomplètes.

## 8. Ordre de livraison proposé

1. Référentiels Région + INSEE + champs personne (NIR chiffré).
2. Engagement / lot / session (n° d'action, objectif, rémunération) + codes prescripteurs.
3. Fiche Région (table, pré-remplissage, contrôle, écran depuis le dossier et le lot).
4. Export + marquage « exporté ».

Chaque étape est livrable seule.

## 9. Points ouverts (côté Région, n'empêchent pas de commencer)

1. **Liste des prescripteurs** (colonne 27) : absente de l'XLS reçu. Peut-être un onglet du « Format d'import » généré depuis le compte de l'organisme sur l'Extranet. En attendant, la clé est saisie à la main sur l'organisation.
2. **Commune de naissance** (57) : code INSEE ou nom ? Code INSEE par défaut.
3. **Colonnes 32, 33, 56, 57, 58** : obligatoires ou non ? Traitées comme facultatives.
4. **Actions interfacées AGORA** : case par lot, cochée par défaut (§ 5.3) ; à confirmer action par action avec la Région.
