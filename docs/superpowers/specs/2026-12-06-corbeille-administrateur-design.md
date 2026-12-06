# Corbeille de l'administrateur — conception

Date : 2026-12-06. Statut : à valider. Plan des sauvegardes, point 3 (« une erreur d'un collègue qui efface quelque chose »).

## 1. Intention

Un collègue supprime par erreur une opportunité, une séance, un financement… Aujourd'hui seuls cinq types (entreprises, personnes, sessions, dossiers, candidatures) ont un bouton **Restaurer** ; une vingtaine d'autres vont à la corbeille sans moyen de revenir, et une vingtaine sont effacés pour de bon. Le seul recours est un développeur ou une sauvegarde.

Le but : **un administrateur répare seul, en un clic, tout ce qui a été effacé par erreur**, sans risque d'abîmer le reste des données.

Décisions de l'utilisateur :

- Celui qui répare : **un administrateur**, pour tout ce qui est effacé.
- Approche : **une page Corbeille centrale** (Administration › Corbeille), pas d'extraction depuis une sauvegarde ni de reconstruction depuis le journal.
- Conservation : **12 mois**, puis effacement définitif.
- Périmètre : les **données du travail**, pas les réglages (modèles d'e-mails, textes de documents, rôles, filtres enregistrés, invitations, champs personnalisés, valeurs des référentiels, modèles de questionnaires, sociétés).
- Découpage : **livraison 1** = la page + Restaurer pour tout ce qui va déjà à la corbeille + correction des pièges actuels ; **livraison 2** = passage à la corbeille de ce qui est aujourd'hui effacé pour de bon.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**

- Une page qui liste tout élément supprimé de l'organisme : type, libellé, **qui** l'a supprimé, **quand**, **jusqu'à quand** il reste récupérable.
- **Restaurer** remet l'élément exactement comme avant (avec ce qui avait été supprimé en même temps que lui), ou refuse avec un message français qui dit quoi faire (« Restaurez d'abord l'opportunité « … » »).
- Après 12 mois dans la corbeille, effacement définitif automatique.

**Non-objectifs**

- Revenir sur une **modification** (valeur écrasée) : hors sujet.
- Restaurer depuis une sauvegarde : le recours extrême reste la machine d'exercice du point 2 (`nas-restore.sh`, réponse « n »), on y lit l'ancienne donnée et on la recopie à la main. La documentation le dit.
- Les factures validées, avoirs, documents émis, signatures : jamais supprimés (inaltérables), donc hors corbeille.
- Les collègues ne gagnent aucun nouveau bouton : les **Restaurer** existants restent tels quels (avec les mêmes correctifs).

**Anti-objectifs** (échec même si « ça marche »)

- Une restauration qui crée une incohérence : doublon, montant dû faux, présence dans un mois clôturé, dossier orphelin, élément restauré sous un parent à la corbeille.
- Une erreur 500 ou un message technique au lieu d'un refus expliqué.
- Une donnée personnelle dans les journaux (règle `$auditPersonal` inchangée).
- Un module qui lit les tables d'un autre (frontières `ModuleBoundariesArchTest`).

## 3. Approches envisagées

| Approche | Pour | Contre | Décision |
|---|---|---|---|
| **A. Corbeille centrale** (registre où chaque module déclare ses éléments) | Un clic, sans risque ; réutilise les suppressions logiques existantes ; respecte les frontières des modules | Touche tous les modules ; les éléments effacés pour de bon doivent passer en suppression logique | **Retenue** |
| B. Extraire un élément d'une sauvegarde | Couvre tout, même l'effacé pour de bon | Recoller à des données qui ont bougé : très risqué, des semaines | Écartée (recours manuel par la machine d'exercice) |
| C. Reconstruire depuis le journal d'audit | Pas de changement de schéma | Données personnelles masquées dans le journal : retour incomplet | Écartée |

## 4. Ce qui existe (inventaire du 2026-12-06)

- Suppression logique (`SoftDeletes`) sur : Organisation, Person, Affiliation, Opportunity, Quote, Activity, Note, Attachment, Candidature, OnlineTest, Brochure, Training, TrainingSession, Dossier, SessionModule, Seance, SessionNote, SessionTask, FollowUpVisit, Room, Trainer (+ réglages hors périmètre : Company, ReferenceItem, SurveyTemplate ; BookletVisit en lecture seule).
- **Aucune colonne `deleted_by`** : l'auteur est dans `audit_logs` (`Auditable` : `event = 'deleted'`, `user_id`, `auditable_type` = alias, `auditable_id` ; index `(tenant_id, auditable_type, auditable_id)`), ce qui suffit.
- Purges existantes : fichiers des fiches à la corbeille après 12 mois (`tms:crm:purge-attachments`), anonymisation RGPD (`tms:crm:gdpr-retention`, `tms:admissions:purge`). Aucun traitement ne supprime définitivement une ligne à la corbeille.
- Pièges relevés (à corriger en livraison 1, § 6.4).

## 5. Expérience

**Administration › Corbeille** (section « Organisme » du menu, droit `trash.manage`).

```
Corbeille                                    Les éléments supprimés restent 12 mois.
[Type : Tout ▾] [Supprimé : 30 derniers jours ▾] [Rechercher…]

Type          Élément                         Supprimé par     Le           Jusqu'au
Opportunité   Formation SST – Garage Martin   Léa Durand       05/12 14:02  05/12/2027  [Restaurer]
Séance        Excel avancé (S-2026-0042) 9 h  Paul Morel       04/12 09:15  04/12/2027  [Restaurer]
Entreprise    Garage Martin                   Léa Durand       02/12 17:40  02/12/2027  [Restaurer] [Voir]
…                                                                          [Afficher plus]
```

- Tri du plus récent au plus ancien ; filtres type, période, texte (sur le libellé).
- **Restaurer** : confirmation (« Restaurer « … » ? Il réapparaîtra là où il était. »), puis succès (« Restauré. » + lien vers l'élément quand il a une page) ou refus expliqué.
- **Voir** : seulement pour les types qui ont déjà une page lisible à la corbeille (fiches, sessions, dossiers, candidatures).
- « Supprimé par » : nom de l'utilisateur du journal ; « Traitement automatique » si `user_id` nul ; « Inconnu » si aucune ligne de journal.
- Un élément supprimé **avec** son parent (rattachements d'une entreprise, par la cascade existante) n'apparaît pas seul : il revient avec le parent. La ligne du parent l'indique (« avec 3 rattachements »).
- Vide : « Rien dans la corbeille. »

## 6. Livraison 1 : la page et Restaurer

### 6.1 Socle (`Core\Trash`)

- Registre `TrashSources::register(TrashSource)` déclaré par chaque module dans son `boot()` (même forme que `TodoSources`), sans import du module par Core. Une source :
  - `key` (ex. `crm.opportunity`), `label` (« Opportunité »), `morphAlias` (pour lire l'auteur dans `audit_logs`) ;
  - `list(TrashQuery $q): array` → lignes `{id, title, deleted_at, detail?, viewUrl?}` triées par `deleted_at` desc, au plus `$q->limit`, strictement avant `$q->before` (curseur), filtrées par période et texte ; sans les éléments supprimés en cascade avec un parent ;
  - `restore(string $id, User $by): RestoreResult` (lève `UserFacingHttpException` 409 pour un refus expliqué) ;
  - `purge(CarbonImmutable $cutoff): int` (facultatif : effacement définitif des seules lignes feuilles non référencées à la corbeille depuis avant `$cutoff`, voir § 6.5).
- `TrashList` fusionne les sources (curseur composite opaque `deleted_at|key|id`, comme `TimelineCursor`), lit les auteurs en **une** requête `audit_logs` par page, isole une source en erreur (ligne « Corbeille indisponible pour : Séances », journalisée, sans arrêter les autres).
- Page `admin/trash` (`TrashController` : index, restore), route sous `can:trash.manage`, limiteur sur la restauration.
- Droit `trash.manage` (groupe Administration, **sans périmètre**), accordé par défaut à `admin_organisme` (par `PermissionSync`, une fois) ; 2FA conseillée comme `audit.view`. Section du guide utilisateur (le test de couverture l'exige).
- Journal : la restauration écrit l'évènement `restored` existant (`Auditable`) ; en plus `trash.restored` (type, id, sans libellé) pour retrouver les restaurations faites depuis la page.

### 6.2 Règles communes de restauration

Chaque `restore` de module, dans une transaction, avec verrou de la ligne :

1. L'élément est encore à la corbeille (sinon 409 « Déjà restauré »).
2. **Parent vivant** : refus si un parent est à la corbeille, en nommant le parent (« Restaurez d'abord l'opportunité « … » ») ; jamais de restauration en chaîne implicite vers le haut.
3. **Unicité** : vérifiée avant `restore()` avec un message clair (code de formation repris, SIRET, rattachement recréé, créneau de séance occupé…) ; jamais une erreur SQL remontée.
4. **États figés** : refus si mois clôturé, session annulée, élément anonymisé (une personne anonymisée ne se restaure pas).
5. **Effets** : les mêmes que la création ou la modification équivalente (Outlook, dernier contact, heures prévues, totaux de session, caches) ; tout envoi après commit.
6. Restaurer depuis un bouton existant d'un écran passe par le **même** service (une seule porte par type).

### 6.3 Types de la livraison 1

| Type | Module | Parent(s) à exiger vivant | Points propres |
|---|---|---|---|
| Entreprise, Personne | Crm | — | Ramène les rattachements supprimés avec elle ; refus si fusionnée ou anonymisée ; conflit de rattachement → message (aujourd'hui 500) |
| Rattachement (supprimé seul) | Crm | personne et entreprise | Unicité du rattachement actif |
| Opportunité | Crm | sa fiche | Outlook comme aujourd'hui |
| Devis (brouillon) | Crm | opportunité | — |
| Action | Crm | fiche, opportunité | Envoie `ActivityChanged` (aujourd'hui oublié) ; dernier contact |
| Note, Pièce jointe | Crm | fiche | Dernier contact recalculé à la suppression et à la restauration ; pièce jointe dont le fichier a été purgé : non restaurable (« fichier effacé ») |
| Formation, Plaquette, Test en ligne | Catalogue / Admissions | — | Formation : code repris → refus ; les liens formation ↔ plaquettes ne sont plus effacés à la suppression (pour revenir avec elle) |
| Session, Dossier, Candidature | Sessions / Admissions | entreprise d'une session intra ; voir § 6.4 | Services existants, complétés |
| Module de session, Séance | Sessions | session (et module) | Mois clôturé, créneau occupé ; heures prévues, totaux, Outlook |
| Note et tâche de session | Sessions | session | — |
| Visite de livret | Sessions | dossier | — |
| Salle, Formateur | Sessions | — | Formateur : personne déjà formateur → refus ; le lien au compte utilisateur, retiré à la suppression, n'est pas remis (message « lien au compte à refaire ») |

### 6.4 Pièges actuels corrigés

- **Dossier depuis un devis** : `dossiers.quote_id` unique non partiel bloque un nouveau dossier tant que l'ancien est à la corbeille → index **partiel** (`deleted_at is null`) ; restaurer un dossier est refusé si un autre dossier vivant existe pour ce devis.
- **Dossier d'une candidature** : restaurer un dossier refusé si la candidature est liée entre-temps à un autre dossier vivant ; `candidatures_dossier_unique` revu de même.
- **Rattachement recréé** : message au lieu d'une erreur 500 à la restauration d'une personne ou d'une entreprise.
- **Action restaurée** : renvoyée à Outlook.
- **Note supprimée** : dernier contact recalculé.
- **Formation** : liens aux plaquettes conservés.

### 6.5 Effacement définitif après 12 mois

- `tms:trash:purge` (quotidien, 4 h 10 Paris, `ForEachTenant`) appelle `purge(now - 12 mois)` de chaque source.
- **Décision de l'utilisateur (option 1) : rien de vivant n'est jamais détruit.** Au bout de 12 mois, tout élément **sort de la corbeille** : la page ne le liste plus (`deleted_at` antérieur à la limite) et il n'est plus restaurable. L'effacement définitif de la ligne n'a lieu que si **chaque source** le déclare sûr : un type **feuille** (note, tâche de session, pièce jointe, séance sans présence, salle, test en ligne, plaquette jamais envoyée…) sans aucune ligne qui le référence. Les types parents (fiches, opportunités, sessions, dossiers, candidatures, formations, formateurs…) ne sont **jamais** supprimés physiquement : ils restent masqués, et leurs données personnelles suivent les règles RGPD existantes (anonymisation). Aucune clé étrangère en cascade n'est jamais déclenchée par la purge. Les fichiers associés sont effacés avec la ligne quand elle est effacée.
- Les règles RGPD existantes restent (anonymisation, purge des fichiers des fiches) et passent en premier : une personne anonymisée n'est plus restaurable.
- Journal `trash.purged` (type, nombre), sans libellé.

## 7. Livraison 2 : ce qui est effacé pour de bon passe par la corbeille

Passage en suppression logique, avec la même source de corbeille et les mêmes règles :

| Élément | Points d'attention |
|---|---|
| Financement d'un dossier | Toutes les lectures (`Billing`, `FundingBalance`, `Due`, encours financeurs) excluent les supprimés ; restauration refusée si le dossier est facturé pour ce financeur (`BillingGuards`) |
| Règlement (+ ses affectations) | `Balances` exclut ; restauration refusée si une affectation dépasserait le reste dû actuel |
| Présence effacée | `Attendances`, heures réalisées, facturation excluent ; refus si mois clôturé ou si une nouvelle présence existe |
| Écart du planning individuel | Heures prévues recalculées |
| Période de fermeture, indisponibilité de formateur | — |
| Période de stage, accueil de stage | Pages de livret vides effacées avec elle : à revoir (peut rester en effacement définitif si trop risqué) |
| Feuilles scannées, preuves de présence, preuves Qualité, fichiers de candidature, reversements | Fichier gardé jusqu'à la purge ; preuves de présence rendues `Auditable` |

Restent en effacement définitif : effacement d'une signature d'émargement (sert à refaire signer, et données personnelles), brouillons de facture (recalculables).

Risque principal : une requête écrite à la main (`DB::table(...)`) qui ne filtre pas `deleted_at`. Chaque table convertie fait l'objet d'une recherche de toutes ses lectures et d'un test « l'élément supprimé ne compte plus ».

## 8. Contraintes

- Règles du dépôt : tenant + RLS, frontières de modules, UUID v7, français, migrations numérotées après la dernière, TDD, `ForEachTenant`, `TenantStorage`, `UserFacingHttpException`.
- Index : tout index unique d'une table à corbeille devient partiel (`where deleted_at is null`) quand une ligne neuve doit pouvoir le reprendre.
- Documentation : `tms/docs/admin.md` (nouveau §), `tms/docs/data-dictionary.md`, guide utilisateur (section Administration), `tms/docs/install.md` (recours par la machine d'exercice), CHANGELOG.

## 8 bis. Précisions après relecture (choix de conception, à vérifier par l'utilisateur)

- **Fiches fusionnées et personnes anonymisées** : absentes de la corbeille (une fusion n'est pas une suppression par erreur ; l'anonymisation relève du RGPD). Jamais effacées par `tms:trash:purge` : leurs règles restent celles de la fusion et du RGPD.
- **« Supprimé avec son parent »** : en livraison 1, seuls les rattachements d'une fiche (règle existante gardée). Toute nouvelle cascade (livraison 2 : règlement et ses affectations) pose **exactement** le même `deleted_at` que le parent, dans la même instruction ; la restauration ne ramène que les enfants de même `deleted_at`.
- **Formateur** : redéclarer une personne déjà formateur à la corbeille la restaure, comme aujourd'hui (c'est une nouvelle saisie, pas une réparation) ; la page Corbeille passe par le même service `Trainers`.
- **Délai de 12 mois** : compté depuis le `deleted_at` courant (une restauration puis une nouvelle suppression repart à zéro). Pour ce qui est déjà à la corbeille à la mise en service, le délai part de la date de mise en service : rien n'est effacé dans les 12 premiers mois.

## 9. Laissé au constructeur

- Nom exact des classes, ordre des sources dans le filtre « Type ».
- Recherche texte : sur le libellé calculé par chaque source ; pour les fiches, la colonne `search_vector` existante.
- Libellé de chaque type (assez précis pour reconnaître l'élément : « Séance du 04/12 9 h – Excel avancé (S-2026-0042) »).
- Découpage de la livraison 1 en plusieurs PR si utile (socle + CRM, puis Sessions, Catalogue, Admissions).
