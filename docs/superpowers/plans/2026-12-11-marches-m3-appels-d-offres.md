# Marchés M3 — appels d'offres : plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans (en ligne, revue de toute la branche à la fin) ou superpowers:subagent-driven-development. Cases `- [ ]` pour le suivi.

**Goal:** un appel d'offres (AO) est une opportunité CRM de type « appel d'offres », avec ses étapes, ses lots à résultat, son groupement, ses pièces et sa date limite ; gagné, il ouvre le formulaire d'engagement M1 pré-rempli.

**Architecture:** Crm apprend les **types d'opportunité** (colonne `kind`, registre `OpportunityKinds` déclaré dans `boot()`, une liste d'étapes par type) et expose deux points d'extension : `OpportunityBlocks` (bloc sur la page d'une opportunité) et l'évènement `OpportunityStageChanged`. Marchés déclare le type `tender`, porte les tables `tenders`, `tender_lots`, `tender_members`, `tender_documents`, et pilote l'étape par le résultat des lots. Crm n'importe jamais Marchés.

**Tech Stack:** Laravel 12 / PHP 8.4, Inertia + React 19 / TS, PostgreSQL 17 (RLS), Pest.

**Spec:** `docs/superpowers/specs/2026-12-11-marches-m3-appels-d-offres-design.md` (autorité, § 8 compris).

## Global Constraints
- Tenant + RLS + `BelongsToTenant` + audit sur chaque nouvelle table ; migrations numérotées **après** `2027_02_18_000010_create_commitment_orders_table.php` (`2027_02_18_000011…`), jouées par `pgsql_owner` ; skill `tms-new-table` avant chaque table.
- Référentiels par organisme stockés par **id**, déclarés par `ReferenceUsage::register` ; le comportement lit `meta`, jamais le code ni le libellé. Valeurs livrées par migration idempotente par organisme (modèle : `2027_02_17_000010_seed_commitment_references.php`) **et** par `CapFormationReferenceSeeder`.
- Frontières : Crm, Core et Catalogue n'importent pas Marches (`ModuleBoundariesArchTest`) ; Marches lit le CRM par `Crm\Public\*` seulement.
- Montants en décimal (12,2) via `Marches\Money` / `brick/math`, jamais de float ; date limite = horodatage, affichée en heure de Paris ; jours de Paris pour J-7 / J-2.
- Fichiers par `TenantStorage` ; e-mails par `TenantMailer` dans un job `TenantAwareJob` ; planifié par `ForEachTenant::run()`.
- Français partout ; TDD ; tests ciblés sur la base dédiée du worktree (skill `tms-worktree-tests`), jamais deux suites en même temps.

## Review Focus
1. Une opportunité standard existante (kind `standard`) se comporte exactement comme avant : étapes, kanban, devis, indicateurs (tests Crm existants verts sans modification).
2. Une étape d'une liste ne s'applique jamais à une opportunité d'un autre type (création, déplacement, kanban, saisie rapide d'action `QuickReportRequest`).
3. Lots → étape : pas de passage automatique tant qu'un lot est « En attente » ; aucun aller-retour entre l'écouteur et l'écriture des lots.
4. E-mail J-7 / J-2 envoyé une seule fois par AO et par échéance, même si la tâche planifiée tourne deux fois ou si la date limite est déplacée puis remise.
5. « Créer l'engagement » deux fois depuis le même AO : un seul engagement lié.

---

### Task 1 : types d'opportunité et étapes par type (Crm)

**Files:**
- Create: `tms/database/migrations/2027_02_18_000011_add_kind_to_opportunities.php` (`kind varchar(30) not null default 'standard'`, index `(tenant_id, kind)`), `tms/app/Modules/Crm/Public/OpportunityKinds.php`.
- Modify: `Core/References/ReferenceList.php` (`case TenderStage = 'tender_stage'`, libellé « Étapes des appels d'offres », `hasOutcome`/`hasProbability` comme `PipelineStage`), `Crm/Opportunities/OpportunityStage.php`, `OpportunityRequest.php`, `StageRequest.php`, `OpportunityController::stage`, `Activities/QuickReportRequest.php`, `Opportunity.php` (`kind` fillable), `CrmServiceProvider` (`ReferenceUsage::register(TenderStage, …)` sur `opportunities.stage_id` et l'historique).
- Test: `tms/tests/Feature/Crm/OpportunityKindsTest.php`.

**Interfaces:**
- Produces: `OpportunityKinds::register(string $kind, string $label, ReferenceList $stages, ?Closure $canCreate = null): void` ; `OpportunityKinds::stagesOf(string $kind): ReferenceList` (`standard` → `PipelineStage` ; type inconnu → `PipelineStage`) ; `OpportunityKinds::options(): list<array{value,label}>` ; `OpportunityKinds::flush()` (tests).
- `OpportunityStage` : chaque méthode qui lisait `ReferenceList::PipelineStage` prend la liste du type : `create` (lit `$attributes['kind']`), `move` (refuse « Cette étape n'existe pas. » si `$to->list !== stagesOf($opportunity->kind)`), `quoteStage()` et `advanceTo` (type `standard` seulement), `closingStage(string $outcome, ReferenceList $list = PipelineStage)`, `options(…, ReferenceList $list = PipelineStage)`.

- [ ] Écrire `OpportunityKindsTest` : une opportunité standard se crée et bouge comme avant ; un type déclaré `tender` (liste `TenderStage` créée dans le test) refuse une étape de `PipelineStage` à la création, au déplacement (`POST …/stage`) et dans la saisie rapide ; `options(list: TenderStage)` ne rend que ses étapes ; `advanceTo` ne bouge jamais un AO.
- [ ] Lancer : `t.sh tests/Feature/Crm/OpportunityKindsTest.php` → échec (registre absent).
- [ ] Implémenter migration, registre, généralisation de `OpportunityStage` et des requêtes.
- [ ] Lancer `t.sh tests/Feature/Crm tests/Arch` → vert (aucun test Crm existant modifié).
- [ ] Commit `feat(crm): opportunity kinds with their own stage list`.

### Task 2 : écrans Crm, points d'extension, devis et leads

**Files:**
- Create: `Crm/Public/OpportunityBlocks.php` (modèle `Sessions\Public\SessionBlocks` : `register(string $key, Closure(Opportunity-id string, User): ?array{title,component,props})`, `for(string $opportunityId, User): list<…>`), `Crm/Public/OpportunityStageChanged.php` (évènement : `opportunityId`, `kind`, `fromStageId`, `toStageId`, `outcome`), `resources/js/components/crm/opportunity-blocks.tsx`.
- Modify: `OpportunityStage::move` (dispatch après commit), `KanbanController` et `OpportunityListQuery` (filtre `kind`, colonnes = étapes du type filtré ; sans filtre : étapes `PipelineStage`, les AO apparaissent seulement dans le kanban filtré et dans la liste), `OpportunityController::show|create|store` (`kind`, `blocks`, étapes du type), pages `crm/opportunities/{index,kanban,show,form}.tsx` (filtre « Type », bouton « Nouvel appel d'offres » quand le type est déclaré et `canCreate` vrai), `Quotes` (création et envoi refusés pour `kind !== 'standard'` : « Un appel d'offres n'a pas de devis : déposez le BPU dans ses pièces. »), `CrmFollowUpSettings` (+ `leadStageIdFor(ReferenceList)`, réglage « Seuil de lead des appels d'offres » dans `CrmSettingsController`), `PipelineIndicators::leads` (seuil de chaque liste), `CommercialSummary::closedStages` (Gagné/Perdu de toutes les listes).
- Test: `tests/Feature/Crm/OpportunityKindScreensTest.php`.

- [ ] Tests : kanban `?kind=tender` montre les colonnes `TenderStage` ; liste filtrée ; page d'une opportunité rend les blocs déclarés ; `OpportunityStageChanged` émis une fois par déplacement (pas quand l'étape ne change pas) ; devis refusé sur un AO ; indicateur « leads » compte un AO passé au seuil AO ; Gagné/Perdu d'un AO comptent dans le résumé commercial ; budget de requêtes du kanban inchangé.
- [ ] Rouge, puis implémentation, puis `t.sh tests/Feature/Crm tests/Arch` vert ; front `lint && types && build`.
- [ ] Commit `feat(crm): opportunity kind filters, blocks and stage event`.

### Task 3 : référentiels et tables des AO (Marchés)

**Files:**
- Create: migrations `2027_02_18_000012_seed_tender_references.php` (listes `tender_stage` : Veille 10 %, Go/No-go 20 %, En rédaction 40 %, Déposé 60 %, Gagné `outcome=won` 100 %, Perdu `outcome=lost`, Infructueux `outcome=lost` ; `tender_role` : Seul `meta.role=solo`, Mandataire `lead`, Co-traitant `member`, Sous-traitant `subcontractor` ; `tender_lot_result` : En attente (sans outcome), Gagné `won`, Perdu `lost`, Infructueux `unsuccessful` ; `tender_document_type` : DC1, DC2, Mémoire technique, BPU / DPGF, Attestations fiscales et sociales, Kbis, Références ; motifs `loss_reason` : Non répondu `meta.tender=no_go`, Lots non retenus `lots_lost`, Infructueux `unsuccessful`), `2027_02_18_000013_create_tenders_tables.php`, `Marches/Tenders/{Tender,TenderLot,TenderMember,TenderDocument}.php`.
- Modify: `ReferenceList` (4 cas), `CapFormationReferenceSeeder`, `MarchesServiceProvider` (morph aliases, `ReferenceUsage::register`, `OpportunityKinds::register('tender', 'Appel d\'offres', ReferenceList::TenderStage, fn (User $u) => $u->can(…opportunities update))`).
- Tables : `tenders` (`opportunity_id` unique FK cascade, `consultation_ref` 100, `subject` text, `platform_url` 500, `deadline_at` timestamptz null, `answer_expected_on` date null, `own_role_id` FK ref null, `commitment_id` FK null `nullOnDelete`, `deadline_notice_sent` jsonb `[]`, créé/maj par, horodatages, softDeletes) ; `tender_lots` (`tender_id`, `number` 20, `title` 200, `amount` decimal(12,2) null, `result_id` FK ref) ; `tender_members` (`tender_id`, `organisation_id`, `role_id`, `share` decimal(5,2) null 0..100 ; unique (`tender_id`, `organisation_id`)) ; `tender_documents` (`tender_id`, `type_id`, `provided` bool, `path` null, `original_name` null, `comment`, unique (`tender_id`, `type_id`)).
- Test: `tests/Feature/Marches/TenderTablesTest.php` (RLS isolée entre deux organismes, référentiels livrés une fois, usages déclarés, arch).

- [ ] Rouge → migrations, modèles, provider → `t.sh tests/Feature/Marches tests/Arch` vert → commit `feat(marches): tender references and tables`.

### Task 4 : écriture d'un AO, lots → étape

**Files:**
- Create: `Marches/Tenders/TenderWriter.php`, `Marches/Tenders/TenderStageSync.php` (écouteur de `OpportunityStageChanged` et règle lots → étape), `Marches/Http/TenderController.php`, routes dans `routes/marches.php` (`POST /tenders` création, `POST /opportunities/{id}/tender` transformation, `PUT /tenders/{tender}`, `POST|DELETE /tenders/{tender}/lots`, `…/members`, `…/documents` avec fichier).
- Interfaces : `TenderWriter::create(array, User): Tender` (crée l'opportunité `kind=tender`, compte = acheteur, étape « Veille », par `Crm\Public` — ajouter `Crm\Public\Opportunities::createOfKind(array, User)` et `convert(string $opportunityId, string $kind, ReferenceItem $stage, User)`) ; `convert(string $opportunityId, User): Tender` (ouverte, sans devis, compte financeur via `Crm\Public\Funders`, sinon 422 en français) ; `saveLot|deleteLot|saveMember|deleteMember|saveDocument|deleteDocument`.
- Règles (spec § 8.1–8.2) : montant de l'opportunité = Σ montants des lots non perdus / infructueux (`Crm\Public\Opportunities::setAmount`) ; quand plus aucun lot n'est en attente → Gagné (≥ 1 gagné), Infructueux (tous `unsuccessful`, motif `unsuccessful`), sinon Perdu (motif `lots_lost`) ; passage manuel à Gagné sans lot gagné refusé « Indiquez d'abord le lot gagné. » (vérifié avant le déplacement : validation déclarée par Marches via `OpportunityKinds::register(…, beforeMove: Closure)`) ; l'écouteur ne modifie jamais les lots.
- Test: `tests/Feature/Marches/TendersTest.php` : création, transformation (refus : close, avec devis, compte non financeur), lots et montant, chaque issue automatique et son motif, pas de mouvement tant qu'un lot attend, Gagné manuel refusé, no-go manuel laisse les lots, pièces (fichier par `TenantStorage`, case cochée), membres (part 0..100, unique), droits (lecture/écriture = droits opportunité, 404 hors périmètre).
- [ ] Rouge → implémentation → `t.sh tests/Feature/Marches tests/Feature/Crm tests/Arch` vert → commit `feat(marches): write tenders, lot results drive the stage`.

### Task 5 : engagement depuis un AO gagné, groupement sur l'engagement

**Files:**
- Create: migration `2027_02_18_000014_add_tender_group_to_commitments.php` (`public_commitments.own_role_id` FK ref null, `tender_id` FK null unique ; table `commitment_members` : `commitment_id`, `organisation_id`, `role_id`, `share`).
- Modify: `CommitmentController::create` (`?tender=` : pré-remplit acheteur, référence, intitulé, DAS, responsable, lots gagnés n° / intitulé, `max_amount` = Σ lots gagnés, rôle et membres ; 422 si l'AO n'est pas gagné ou a déjà un engagement), `CommitmentWriter::create|update` (membres, rôle, `tender_id` ; un seul engagement par AO, sous verrou), pages `marches/form.tsx` et `marches/show.tsx` (groupement, lien vers l'AO), bloc AO (lien vers l'engagement).
- Test: `tests/Feature/Marches/TenderCommitmentTest.php` : pré-remplissage exact, deux créations → un seul engagement, AO non gagné refusé, groupement modifiable ensuite, engagement sans AO peut porter un groupement.
- [ ] Rouge → implémentation → tests Marches + Arch verts → commit `feat(marches): create the commitment of a won tender`.

### Task 6 : date limite — « À traiter », e-mails J-7 / J-2, réglage

**Files:**
- Create: `Marches/Tenders/TenderDeadlines.php` (`dispatchAll(): int` par `ForEachTenant::run`, job `TenderDeadlineMail` `TenantAwareJob`), mail `Marches/Mail/TenderDeadlineMail.php` (+ vue), commande `tms:marches:tender-deadlines` planifiée `dailyAt('07:00')->timezone('Europe/Paris')` dans `routes/console.php`, `Marches/Todo/TendersTodo.php`.
- Modify: `MarchesSettings` (`tenderNoticeDays()` 1..60, défaut 7) et sa page.
- Règles : AO ouverts dont `deadline_at` tombe à J-7 ou J-2 (jours de Paris) → un e-mail au responsable, marqué dans `deadline_notice_sent` (`'2026-12-18T12:00:00+01:00:7'` : échéance + seuil, pour qu'une date déplacée renvoie) ; « À traiter » (groupe Marchés) : AO ouverts du responsable dont la date limite est dans le préavis, ou à moins de 7 jours avec une pièce non fournie.
- Test: `tests/Feature/Marches/TenderDeadlinesTest.php` (`travelTo`) : J-7 et J-2 envoyés une fois, double passage sans doublon, date déplacée renvoie, AO clos ou sans date ignoré, compte « À traiter » du seul responsable, réglage 1..60.
- [ ] Rouge → implémentation → verts → commit `feat(marches): remind tender deadlines`.

### Task 7 : écrans AO et documentation

- Bloc « Appel d'offres » sur la page de l'opportunité (`OpportunityBlocks`, composant `resources/js/components/marches/tender-block.tsx`) : consultation, date limite (heure de Paris), lots et résultats, groupement, pièces à cocher et fichiers, bouton « Créer l'engagement » (AO gagné, droit `marches.manage`) ; formulaire « Nouvel appel d'offres » ; action « Transformer en appel d'offres ».
- Tests de pages (`TenderPagesTest.php`) : props du bloc, liens, boutons selon droits ; budget de requêtes de la page opportunité.
- Docs : `tms/docs/marches.md` (§ appels d'offres), `tms/docs/crm.md` (types d'opportunité, seuil de lead AO), `tms/docs/admin.md` (référentiels, réglages), `tms/docs/data-dictionary.md` (5 tables + colonnes), guide `resources/guide/marches/*`, `app/Modules/Marches/CLAUDE.md` et `app/Modules/Crm/CLAUDE.md` (registres), CHANGELOG `[Non publié]`.
- [ ] Rouge → écrans → `t.sh tests/Feature/Marches tests/Feature/Crm tests/Arch` + guide ; front `lint && types && build` ; pint ; phpstan → commit `feat(marches): tender screens` puis `docs(marches): document tenders`.
