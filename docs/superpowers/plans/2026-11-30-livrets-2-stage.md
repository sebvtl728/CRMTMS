# Livrets, étape 2 : livret de stage — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** un livret de stage par période de stage d'un stagiaire non alternant : le stagiaire décrit ses activités et signe par lien, puis le lien du tuteur part tout seul (appréciation, grille côté stage, signature) ; envoi automatique le dernier jour de la période à 13 h 30 (désactivé par défaut), rappels, PDF.

**Architecture :** tout dans le socle `Sessions/Booklets` (Sessions n'importe jamais Admissions). Les pages de stage sont des `follow_up_pages` `part = placement`. Une nouvelle table `follow_up_links` porte les liens du socle (générique : l'étape 3 y fera passer les liens du livret entreprise). Mécanique de lien, code et signature reprise de `Admissions/Booklet` (`BookletLinks`, `BookletAnswering`, `SendBookletLink`, `PublicBookletController`), réécrite côté Sessions.

**Tech Stack :** Laravel 12, Inertia React, PostgreSQL RLS, Pest.

**Spec :** `docs/superpowers/specs/2026-11-30-livrets-centre-entreprise-stage-design.md` (§ 1, 2, 5, 7, 8, 10, 11.2, 11 bis 3, 5, 7). Étape 1 : `docs/superpowers/plans/2026-11-30-livrets-1-socle-centre.md`.

## Global Constraints

- Règles de `CLAUDE.md` : tenant + RLS + `BelongsToTenant` + `Auditable` sur toute table ; UI en français ; jobs `TenantAwareJob` ; aucune donnée personnelle en clair dans l'audit (`$auditPersonal`) ni dans les logs ; `UserFacingHttpException` pour un message affiché ; TDD.
- Sessions n'importe ni Admissions ni Documents ; Admissions ne nomme jamais `follow_up_*` (`ModuleBoundariesArchTest`).
- Profil stage = au moins une période de stage dans une session où la personne a une inscription vivante du dossier, **et** la personne n'est pas l'apprenti du dossier. Indépendant de la case « Livret de suivi » du catalogue (spec § 1, § 11 bis 7).
- Lien : 40 caractères, seul le sha256 gardé, 30 jours de Paris, un lien ouvert par page et signataire, e-mail de la fiche figé sur le lien ; code HMAC 6 chiffres, 10 min, 5 essais, 1 par minute ; même 404 pour tout lien invalide.
- Le tuteur ne voit que sa page de stage (jamais la page centre, ni une autre période, ni les autres stagiaires).
- Une page saisie ne s'efface jamais ; une période dont une page est saisie ne se supprime plus (409, français).
- Automatisme « Livret de stage » **désactivé par défaut** ; aucun envoi sans adresse valide.
- Ne jamais toucher `tms/VERSION`.

## Review Focus

1. Stagiaire avec dates propres de stage : le dernier jour est le sien (`PlacementPeriods::datesFor`), pas celui de la période commune.
2. Alternant inscrit à une session qui a des stages : aucune page de stage, aucun lien, rien dans l'onglet.
3. Tuteur changé après l'envoi : le lien ouvert de l'ancien tuteur se ferme au prochain envoi ; l'ancien tuteur ne peut plus signer.
4. Stagiaire qui signe alors que le tuteur n'a pas d'adresse : signature gardée, pas d'erreur côté stagiaire, ligne « À traiter ».
5. Période déplacée après l'envoi : la page suit (clé = période), le PDF montre les nouvelles dates.

---

### Task 1 : tuteur de stage et garde-fou de suppression

**Files :** migration `add_tutor_to_placement_period_hosts` ; `Sessions/Planning/PlacementPeriods.php`, `PlacementPeriodHost.php`, `PlacementController.php` ; front de l'onglet Planning › Stages (composant existant des stages) ; `docs/data-dictionary.md`.

**Interfaces — Produces :**
- `placement_period_hosts.tutor_person_id` uuid nul, sans FK (personne CRM, gardée par `Crm\Public\Fiches`).
- `PlacementPeriods::setHost(..., ['organisation_id', 'tutor_person_id', 'starts_on', 'ends_on'])` : un nouveau tuteur doit être une personne vivante (`Fiches`), sinon « Personne introuvable. » ; l'actuel gardé même s'il est passé à la corbeille.
- `rows()` : chaque stagiaire porte `tutor: ?{id, label, email: bool}`.
- `PlacementPeriods::delete` : 409 « Ce stage a un livret commencé : il ne se supprime plus. » si une `follow_up_pages` `part = placement` de la période a du contenu (entrées, observations ou une signature).
- UI : à côté de l'entreprise d'accueil, champ **Tuteur** (recherche de personne + création rapide, même composant que les autres choix de personne de l'application).

- [ ] Tests (Pest) : tuteur enregistré puis lu dans `rows()` ; personne inconnue → 422 « Personne introuvable. » ; période avec page saisie → 409 ; période avec page vide → supprimée.
- [ ] RED, implémentation, GREEN, commit `feat(sessions): placement tutor and booklet guard`.

### Task 2 : profil et pages de stage

**Files :** `Sessions/Booklets/BookletProfile.php`, nouveau `Sessions/Booklets/PlacementPages.php`, `FollowUpPage.php`.

**Interfaces — Produces :**
- `BookletProfile` : `placement` = règle des Global Constraints (requêtes groupées dans `forMany`).
- `PlacementPages::of(string $dossierId, string $personId): list<array{period_id, label, from, to, host: ?string, tutor: ?{id, label, email: bool}, enrolment_id, page: ?FollowUpPage, state: 'upcoming'|'open'|'trainee_signed'|'signed'}>` : une entrée par période des sessions de ses inscriptions vivantes du dossier (dates de `datesFor`), plus les périodes qui ont une page saisie (spec § 11 bis 3), triées par date de début.
- `PlacementPages::page(string $periodId, string $dossierId, string $personId): FollowUpPage` (crée la page vide sous verrou du dossier ; jamais pour un alternant : 409 « Pas de livret de stage pour un alternant. »).
- `PlacementPages::markPaper(FollowUpPage, string $signer, User $by)` : « Signé sur papier », comme le livret d'apprentissage.
- Contenu : `entries = {activities: string ≤ 5000}` (stagiaire), `observations = {appreciation: string ≤ 5000}` (tuteur).

- [ ] Tests : stagiaire avec deux périodes → deux entrées ; dates propres reprises ; alternant → `placement` faux et `of()` vide ; inscription annulée avec page saisie → période toujours listée.
- [ ] RED, implémentation, GREEN, commit `feat(sessions): placement pages of the follow-up booklet`.

### Task 3 : liens du socle et e-mails

**Files :** migration `create_follow_up_links_table` ; `Sessions/Booklets/FollowUpLink.php`, `FollowUpLinks.php`, `SendFollowUpLink.php` ; modèles d'e-mails (même registre que `booklet_*` : `placement_booklet_trainee`, `placement_booklet_tutor`, `placement_booklet_code`, avec `{lien}` obligatoire pour les deux premiers) ; `ModuleBoundariesArchTest` (table interdite hors Sessions) ; `data-dictionary.md`.

**Interfaces — Produces :**
- `follow_up_links` : `id`, `tenant_id`, `follow_up_page_id` (FK cascade), `signer` (`trainee`|`tutor`, CHECK), `person_id`, `email`, `signer_name`, `token_hash` (unique), `expires_at`, `closed_at`, `code_hash`, `code_sent_at`, `code_tries`, `email_status`, `email_error_code`, `created_by`, timestamps ; `email`, `signer_name` dans `$auditPersonal`.
- `FollowUpLinks::send(FollowUpPage $page, string $signer, ?User $by): FollowUpLink` (verrou de la page ; destinataire = la personne du stagiaire ou le tuteur de la période ; 409 « Ajoutez l'e-mail du stagiaire sur sa fiche. » / « Ajoutez l'e-mail du tuteur sur sa fiche. » / « Indiquez le tuteur du stage. » / « Cette page est déjà signée. » ; le tuteur seulement après la signature du stagiaire : « Le stagiaire n'a pas encore signé. ») ; ferme le lien ouvert précédent ; `SendFollowUpLink` (`TenantAwareJob`, `ShouldBeEncrypted`, après commit, `TenantMailer`, motif d'échec sans texte du serveur).
- `FollowUpLinks::find(string $token): ?FollowUpLink` (null pour tout cas invalide : inconnu, expiré, fermé, page anonymisée, dossier à la corbeille) ; `openFor(FollowUpPage, string $signer): ?FollowUpLink`.

- [ ] Tests : envoi au stagiaire (job en file, hash seul en base) ; renvoi ferme l'ancien ; sans e-mail → 409 ; tuteur avant signature du stagiaire → 409 ; `find` d'un lien expiré → null.
- [ ] RED, implémentation, GREEN, commit `feat(sessions): follow-up booklet links`.

### Task 4 : page publique, code et signature

**Files :** `Sessions/Booklets/PlacementAnswering.php`, `PublicFollowUpBookletController.php`, routes web publiques `livret-suivi/{token}` (`FollowUpLinks::PUBLIC_PATH` ; `livret/{token}` est déjà pris par le livret d'apprentissage) (`show`, `save`, `code`, `sign`), throttles `follow-up-booklet-public*` par jeton + adresse ; `resources/js/pages/public/follow-up-booklet.tsx` (reprendre la présentation de `public/booklet.tsx` ; extraire un composant partagé si cela évite de dupliquer le pavé code + signature).

**Interfaces — Produces :**
- `view(FollowUpLink)` : « Votre stage chez <entreprise> du <de> au <à> », stagiaire : champ activités ; tuteur : activités du stagiaire en lecture, appréciation, grille côté stage de cette période (`FollowUpGrid`, `side = placement`, `placement_period_id`) ; jamais la page centre ni d'autres périodes.
- `save` (fusion ; refus si le signataire a signé ; le stagiaire ne modifie plus après sa signature), `sendCode` / `sign` (règles de `BookletAnswering` ; dessin `SignatureDrawing`, zone `TenantStorage` `booklet_signatures`). La signature du stagiaire envoie le lien du tuteur **après commit** ; si l'envoi est impossible (pas de tuteur, pas d'e-mail), la signature reste et rien n'est montré au stagiaire.

- [ ] Tests : parcours complet stagiaire → tuteur (pages signées, lien du tuteur créé) ; tuteur sans e-mail → stagiaire signé sans erreur ; mauvais code ×5 → « Trop d'essais » ; lien invalide → 404 identique ; le tuteur ne lit pas la page centre (props).
- [ ] RED, implémentation, GREEN, commit `feat(sessions): public placement booklet page`.

### Task 5 : écran formateur, grille et PDF

**Files :** `BookletView.php`, `FollowUpBookletController.php` (routes d'envoi et « signé sur papier » sous `sessions.booklets.*`, retour sur le même onglet / sous-onglet), `FollowUpGrid.php`, nouveau `PlacementPdf.php` + `resources/views/documents/follow-up-booklet-placement.blade.php`, `resources/js/components/sessions/follow-up-booklet.tsx`.

**Interfaces — Produces :**
- Sous-onglet **Stage** (`partie=stage`) quand `placement` : une carte par période (dates, entreprise, tuteur, état, activités et appréciation en lecture, « Envoyer au stagiaire », « Envoyer au tuteur », « Signé sur papier ») ; boutons masqués sans droit de modifier.
- Grille : une colonne par période de stage (lecture seule pour le formateur).
- « Télécharger le PDF du livret de stage » : une section par période (dates, entreprise, tuteur, activités, appréciation, grille de la période, signatures).

- [ ] Tests : props `booklet.tabs` contient `stage` pour un stagiaire avec période, pas pour un alternant ; envoi depuis l'onglet → redirection `?onglet=livret&partie=stage` ; PDF rendu (Gotenberg simulé comme les autres PDF).
- [ ] RED, implémentation, GREEN, commit `feat(sessions): placement tab and pdf of the follow-up booklet`.

### Task 6 : automatisme 13 h 30, rappels, « À traiter »

**Files :** `Core/Automation/AutomationSettings.php` (`placementBooklet()`, défaut faux), écran Administration › Automatismes ; nouveau `Sessions/Booklets/PlacementAutomation.php` ; `LastDayAutomations` (appel `runLastDay`) ; registre `DailyAutomations` (`placement_booklet` : rappels) ; `AutomationSends` (types `placement_booklet`, `placement_booklet_reminder`) ; `SessionsTodo` (lignes « Livrets de stage sans tuteur » et « Livrets de stage sans e-mail du stagiaire »).

**Interfaces — Produces :**
- `runLastDay(CarbonImmutable $now)` : si le réglage est actif, pour chaque stage dont **le dernier jour du stagiaire** est aujourd'hui (rattrapage 30 jours si un passage a manqué), page non signée par le stagiaire et sans lien ouvert : lien au stagiaire, une fois (`claim` sur la page) ; envoi impossible → `release`.
- Rappels J+7 / J+14 du premier lien d'un signataire non signé (règle de `BookletAutomation::reminders`).
- « À traiter » : même requête que l'écran Formation › Livrets filtré sur la partie stage.

- [ ] Tests : réglage éteint → rien ; dernier jour propre du stagiaire → un lien, deuxième passage → aucun ; alternant → rien ; rappel J+7 ; sans tuteur → compté dans « À traiter ».
- [ ] RED, implémentation, GREEN, commit `feat(sessions): placement booklet automation`.

### Task 7 : RGPD, documentation

**Files :** `Sessions/Gdpr/BookletAnonymisation.php` (pages de stage, liens : e-mail, nom effacés, liens fermés), `BookletMerge.php` (`follow_up_links.person_id`, `placement_period_hosts.tutor_person_id`), export « livrets » ; `tms/docs/sessions.md` (Livrets de suivi : stage), `tms/docs/admin.md` (Automatismes), `data-dictionary.md`, `CHANGELOG.md` (« Non publié »).

- [ ] Tests : anonymisation du stagiaire efface activités, signatures, e-mails de ses liens et les ferme ; fusion repointe le tuteur.
- [ ] RED, implémentation, GREEN ; filtres ciblés (Booklet, Placement, FollowUp, Automation, ModuleBoundaries), pint, phpstan, lint/types/build ; commit `feat(sessions): placement booklet gdpr and docs`.
