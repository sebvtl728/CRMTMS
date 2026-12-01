# Documentation par rôle — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** chaque utilisateur ouvre par un lien (`/aide`) la documentation de ce que ses droits réels lui permettent. L'administrateur prévisualise celle d'un rôle ou d'un utilisateur, puis l'envoie à un utilisateur ou à tous les utilisateurs d'un rôle. Les captures sont prises sur un jeu de démonstration fictif.

**Architecture :**
- Le registre `Core\Guide\UserGuide` reçoit les `GuideSection` que chaque module déclare dans son `boot`. Chaque section contient un fichier Markdown, les droits exigés (tous) et, au besoin, les périmètres admis.
- `UserGuide::for(GuideReader)` assemble les sections visibles pour un utilisateur ou pour un rôle (aperçu).
- `GuideRenderer` transforme le Markdown en HTML sûr.
- Pages Inertia : `guide/show`, la page « Ma documentation », et `admin/guide`, l'aperçu, les réglages et l'envoi.
- Le job `SendUserGuide` envoie le modèle d'e-mail `user_guide`.
- La commande `tms:demo:seed`, réservée au bac à sable, appelle le registre `Core\Platform\Demo\DemoData`, que chaque module alimente.
- Le script Playwright `guide:captures` produit `public/guide/captures/*.png`.

**Tech Stack :** Laravel 12, PHP 8.4, Pest, Inertia + React 19 / TypeScript, Tailwind/shadcn, `Str::markdown` (league/commonmark), Playwright.

**Spec :** `docs/superpowers/specs/2026-12-01-documentation-par-role-design.md`

## Global Constraints

- Français partout (textes, messages, e-mails) ; aucun nom de droit, de commande ou de classe dans le contenu de la documentation.
- Aucun test sur un nom de rôle : `$user->can()`, `Scopes::of()`, les permissions du rôle et `role_permission_scopes` (ligne absente = `all`).
- `admin/guide` et ses actions sont réservés au droit `users.manage` (`Permissions::USERS_MANAGE`).
- Réglages dans `tenants.settings['guide']`, avec deux clés :
  - `welcome` : 2 000 caractères au plus ;
  - `contact` : 300 caractères au plus.
  Ils sont affichés comme du texte, jamais interprétés.
- Markdown : `Str::markdown($md, ['html_input' => 'escape', 'allow_unsafe_links' => false])`.
- E-mail `user_guide` :
  - `{lien}` obligatoire ;
  - texte simple (vue `mail.plain-text`) ;
  - `TenantMailer`, `TenantAwareJob`, `afterCommit`, 3 essais, backoff [60, 300] ;
  - un échec ne remonte jamais le texte du serveur.
- Audit : `guide.sent` avec `recipient_user_id` ou `role_id` et `count`, sans adresse e-mail ; `guide.settings.updated`.
- DESIGN.md pour la page, la version imprimée et l'e-mail :
  - tokens et composants shadcn existants seulement, aucune couleur ou valeur en dur, ni ombre ni dégradé ;
  - corps du texte : 17 px, interligne 1,47 ;
  - titres en graisse 600 avec un espacement de lettres négatif ;
  - un seul bleu d'action ;
  - captures en `rounded-sm` avec un contour fin (hairline), encadrés en `rounded-lg`.
- Jeu de démonstration :
  - refusé hors `Sandbox::enabled()` ;
  - idempotent ;
  - aucun mot de passe dans le dépôt : mot de passe pris dans `TMS_DEMO_PASSWORD`, sinon tiré au hasard et affiché une fois ;
  - écritures par les services des modules, jamais par INSERT direct ;
  - frontières de modules respectées (`ModuleBoundariesArchTest`).
- Tests via la pile Docker du worktree (skill `tms-worktree-tests`), une seule suite Pest à la fois ; migrations avec `--database=pgsql_owner` (aucune n'est prévue).
- Commits en anglais, style conventionnel ; branche `claude/documentation-par-role`.

## Review Focus

1. **Utilisateur sans rôle ni droit** (compte sans rôle) : `/aide` affiche « Prise en main » seule, sans erreur → test dans la tâche 3.
2. **Formateur pur (« Ses séances »)** : il voit les sections formateur, jamais « Planning des séances » de gestion → test dans la tâche 1 (scopes) et la tâche 6 (couverture).
3. **Envoi en masse d'un rôle qui compte des comptes désactivés ou des invitations non acceptées** : ces comptes ne reçoivent rien, et le nombre affiché exclut ces comptes → test dans la tâche 4.
4. **Utilisateur désactivé entre la mise en file et l'envoi** : le job n'envoie rien → test dans la tâche 4.
5. **Mot d'accueil contenant du HTML ou du Markdown** (`<script>`, `**gras**`) : le texte s'affiche littéralement → test dans la tâche 3. Un fichier de section qui contient `<img onerror>` est échappé → test dans la tâche 2.

---

### Task 1 : registre des sections et lecteurs

**Files :**
- Create : `tms/app/Modules/Core/Guide/GuideSection.php`, `UserGuide.php`, `GuideReader.php`, `UserGuideReader.php`, `RoleGuideReader.php`
- Test : `tms/tests/Unit/Core/Guide/UserGuideTest.php`, `tms/tests/Feature/Core/Guide/GuideReaderTest.php`

**Interfaces — Produces :**
- `final readonly class GuideSection(string $key, string $chapter, string $title, int $order, string $file, list<string> $requires = [], ?list<AccessScope> $scopes = null)`
  - `$file` est un chemin relatif à `resource_path('guide')`.
  - `$scopes` s'applique au périmètre de `$requires[0]`.
- `interface GuideReader { public function holds(string $permission): bool; public function scope(string $permission): ?AccessScope; public function roleLabel(): ?string; }`
- `UserGuideReader(User $user)` : `can`, `Scopes::of`, `$user->role()?->label`.
- `RoleGuideReader(RoleModel $role)` : les permissions du rôle, `role_permission_scopes`, avec `all` par défaut pour un droit à périmètre ; pour un droit sans périmètre, `scope()` renvoie null.
- `UserGuide::register(GuideSection $s): void` lève `LogicException` sur une clé en double.
- `UserGuide::forget(string $key): void` sert aux tests.
- `UserGuide::sections(): list<GuideSection>` renvoie toutes les sections enregistrées.
- `UserGuide::for(GuideReader $r): list<array{chapter: string, sections: list<array{section: GuideSection, scope_note: ?string}>}>` :
  - les chapitres suivent l'ordre de leur premier enregistrement ;
  - les sections sont triées par `order`.
- `UserGuide::scopeNote(AccessScope $s): string` renvoie, selon le périmètre :
  - `Own` : « Vous voyez les éléments dont vous êtes responsable ou que vous avez créés. »
  - `Das` : « Vous voyez les éléments des DAS que vous suivez. »
  - `All` : « Vous voyez tout l'organisme. »
  - `Trainer` : « Vous voyez les séances que vous animez. »

  `scope_note` est renseignée seulement si `requires[0]` est un droit à périmètre.

- [ ] **Step 1 : écrire les tests unitaires** avec un faux `GuideReader` :
  - `it('shows a common section to everyone')` : `requires = []`, visible par un lecteur sans droit.
  - `it('needs every required permission')` : `requires = ['a.view','a.update']` est caché si seul `a.view` est détenu.
  - `it('filters on the scope of the first permission')` :
    - une section avec `scopes=[Trainer]` est visible pour le périmètre `Trainer` et cachée pour `All` ;
    - une section avec `scopes=[Own,Das,All]` donne l'inverse.
  - `it('orders chapters by first registration and sections by order')`.
  - `it('adds the scope note of the first permission')` : la note vaut « Vous voyez les éléments des DAS que vous suivez. » pour `Das`.
  - `it('refuses a duplicate key')`.
- [ ] **Step 2 : lancer et voir l'échec** : `docker compose exec app php artisan test --filter=UserGuideTest` → FAIL (classe absente).
- [ ] **Step 3 : implémenter** `GuideSection`, `GuideReader` et `UserGuide`.
- [ ] **Step 4 : écrire le test d'intégration** `GuideReaderTest` :
  - un rôle personnalisé (`RoleCatalogue`) avec `crm.fiches.view` sur `das` : `RoleGuideReader` répond `holds = true` et `scope = Das` ;
  - un utilisateur de ce rôle : `UserGuideReader` donne le même résultat ;
  - un droit sans ligne de périmètre donne `All`.
- [ ] **Step 5 : implémenter** les deux lecteurs, puis lancer `--filter='UserGuideTest|GuideReaderTest'` → PASS.
- [ ] **Step 6 : commit** `feat(core): user guide registry and readers`.

### Task 2 : rendu Markdown des sections

**Files :**
- Create : `tms/app/Modules/Core/Guide/GuideRenderer.php`, `tms/resources/guide/.gitkeep`
- Test : `tms/tests/Unit/Core/Guide/GuideRendererTest.php` (fixtures dans `tms/tests/Fixtures/guide/`)

**Interfaces — Produces :**
- `GuideRenderer::html(GuideSection $s): string`, qui fonctionne ainsi :
  - le fichier est lu à partir de la racine `config('guide.path', resource_path('guide'))` (`GuideRenderer::root()`, que les tests surchargent par `config()`) ;
  - les images `![légende](capture:nom)` deviennent `/guide/captures/nom.png` ;
  - le rendu passe par `Str::markdown` avec les options des contraintes globales ;
  - le résultat est mis en cache sous la clé `guide:html:<sha1 du contenu>` (pas de préfixe tenant : aucune donnée d'organisme).
- `GuideRenderer::captures(string $markdown): list<string>` renvoie les noms des captures citées.

- [ ] **Step 1 : tests** :
  - `it('renders markdown to html')` : un titre `##` donne `<h2>` ;
  - `it('resolves capture images')` : `![Liste](capture:crm-devis-liste)` contient `src="/guide/captures/crm-devis-liste.png"` et `alt="Liste"` ;
  - `it('escapes raw html')` : un fichier contenant `<img src=x onerror=alert(1)>` ne produit aucune balise `<img` avec `onerror` ;
  - `it('drops javascript links')` : `[x](javascript:alert(1))` ne produit aucun `href="javascript:` ;
  - `it('lists the captures of a file')`.
- [ ] **Step 2 :** lancer et voir l'échec.
- [ ] **Step 3 :** implémenter. La substitution `capture:` se fait sur le Markdown avant le rendu, avec la regex `/\]\(capture:([a-z0-9-]+)\)/`.
- [ ] **Step 4 :** lancer et voir PASS ; **commit** `feat(core): render guide sections safely`.

### Task 3 : réglages et page « Ma documentation »

**Files :**
- Create : `tms/app/Modules/Core/Guide/GuideSettings.php`, `GuideController.php`, `GuideServiceProvider.php` (enregistré dans `bootstrap/providers.php`, avant les modules), `tms/routes/guide.php` (requis dans `routes/web.php`), `tms/resources/js/pages/guide/show.tsx`, `tms/resources/js/components/guide/guide-document.tsx`, `tms/resources/css/guide.css` (importé dans `resources/css/app.css`)
- Modify : `tms/resources/js/components/user-menu-content.tsx` (entrée **Aide**, icône `LifeBuoy`, vers `route('guide.show')`)
- Test : `tms/tests/Feature/Core/Guide/GuidePageTest.php`

**Interfaces :**
- Consumes : tâche 1 (`UserGuide::for`, `UserGuideReader`) et tâche 2 (`GuideRenderer::html`).
- Produces :
  - `GuideSettings::get(): array{welcome: string, contact: string}`, avec des chaînes vides par défaut ;
  - `GuideSettings::save(array $values): void`, qui valide `welcome` (`nullable|string|max:2000`) et `contact` (`nullable|string|max:300`) avec les messages « 2 000 caractères au plus. » et « 300 caractères au plus. » ; le modèle à suivre est `AutomationSettings::save` ;
  - la route `GET /aide` nommée `guide.show` (middleware `auth`) ;
  - le composant React `GuideDocument({ document, settings, banner? })`, réutilisé par la tâche 4 ;
  - les props partagées par `show` et l'aperçu :
    `document: { role: string|null, chapters: {title: string, slug: string, sections: {key: string, title: string, scope_note: string|null, html: string}[]}[] }`
    et `settings: {welcome: string, contact: string}`.
  - `GuideController::documentFor(GuideReader $r): array`, qui construit `document` ; le slug vient de `Str::slug($chapter)`.

**Contenu de la page :**
- un titre « Ma documentation » ;
- le mot d'accueil et le contact, s'ils sont renseignés, dans un encadré `rounded-lg` avec un contour fin, texte affiché avec `whitespace-pre-line` ;
- la phrase « Cette documentation correspond à vos droits actuels (rôle : X). », ou « … (aucun rôle). » ;
- un sommaire avec des ancres ;
- un bouton **Imprimer** (`window.print()`, composant `Button`) ;
- les sections, avec le HTML rendu sous la classe `.guide-prose`, la seule à injecter du HTML.

**Feuille `guide.css` :**
- styles `.guide-prose` (h2, h3, p, ol, ul, img, blockquote pour « Bon à savoir ») par `@apply` de tokens Tailwind existants : texte `text-foreground`, liens `text-primary`, contours `border-border`, encadré `bg-muted` ;
- `@media print` : barre latérale et en-tête masqués, `break-before: page` par chapitre, images `max-width: 100%`.

- [ ] **Step 1 : tests de fonctionnalité** (pattern des tests Core existants : organisme, utilisateur, `actingAs`) :
  - `it('requires authentication')` : une visite anonyme est redirigée vers `/login`.
  - `it('shows only the sections of the user permissions')` :
    - enregistrer deux sections factices dans le test (requires `[]` et `['crm.quotes.view']`), avec des fixtures ;
    - un utilisateur sans droit devis voit la première seule (assertions Inertia `component('guide/show')`, `has('document.chapters', 1)`).
  - `it('shows the welcome text as plain text')` : `GuideSettings::save(['welcome' => '<script>x</script> **gras**'])` ; la prop `settings.welcome` est identique, et la page TSX l'affiche par `{settings.welcome}` (vérification e2e à la tâche 9).
  - `it('works for a user without role')`.
  - `it('keeps the settings of each organisme apart')` : un réglage fait dans l'organisme A est invisible dans B.
- [ ] **Step 2 :** lancer et voir l'échec.
- [ ] **Step 3 :** implémenter les réglages, le contrôleur, la route, le provider, la page, le composant, le CSS et l'entrée de menu.
- [ ] **Step 4 :** lancer le test → PASS ; puis `docker compose run --rm vite sh -c "npm run lint && npm run types && npm run build"` → OK.
- [ ] **Step 5 : commit** `feat(core): « Ma documentation » page`.

### Task 4 : Administration › Documentation (aperçu, réglages, envoi)

**Files :**
- Create : `tms/app/Modules/Core/Guide/GuideAdminController.php`, `GuideSending.php` (service), `SendUserGuide.php` (job), `UserGuideMail.php` (Mailable texte), `GuideMailTemplate.php`, `tms/resources/js/pages/admin/guide/index.tsx`
- Modify :
  - `tms/routes/guide.php` ;
  - `tms/resources/js/components/app-sidebar.tsx` : `{ title: 'Documentation', url: '/admin/guide', icon: BookOpen, permission: 'users.manage', section: 'organisme' }` après « Rôles et droits » ;
  - `tms/resources/js/pages/admin/users/index.tsx` : action de ligne **Envoyer la documentation** (utilisateur actif seulement), qui envoie un POST vers `admin.guide.send-user`.
- Test : `tms/tests/Feature/Core/Guide/GuideAdminTest.php`, `SendUserGuideTest.php`

**Interfaces :**
- Consumes : tâche 3 (`GuideController::documentFor`, `GuideSettings`, `GuideDocument`) et tâche 1 (lecteurs).
- Produces : les routes, préfixe `admin/guide`, noms `admin.guide.*`, middleware `auth` et `can:users.manage` :
  - `GET /` (`index`), avec la query `?role=<id>` ou `?user=<id>` pour l'aperçu. Props :
    - `roles: {id, label, active_users: int}[]` ;
    - `users: {id, name, role: string|null}[]` (actifs) ;
    - `settings` ;
    - `preview: {document, banner: string}|null`.
  - `PUT settings` (`settings`) : journalise `guide.settings.updated`.
  - `POST users/{user}` (`send-user`) : refuse un utilisateur désactivé avec une erreur de validation « Ce compte est désactivé. ».
  - `POST roles/{role}` (`send-role`) : renvoie le flash « N e-mail(s) mis en file. » ; avec 0 utilisateur, l'erreur de validation est « Aucun utilisateur actif n'a ce rôle. ».
- `GuideSending::toUser(User $to, User $by): void` et `GuideSending::toRole(RoleModel $role, User $by): int` :
  - un job par destinataire, `afterCommit` ;
  - l'audit `guide.sent` est écrit une fois par appel ;
  - les destinataires de `toRole` sont les utilisateurs actifs (`deactivated_at` nul) dont `role()` est ce rôle ; une invitation non acceptée n'est pas un utilisateur et n'est donc pas visée.
- `SendUserGuide(string $userId)` (`TenantAwareJob`) :
  - il relit l'utilisateur et ne fait rien si l'utilisateur est absent ou désactivé ;
  - il remplit `MailTemplates::render('user_guide', ['destinataire' => $user->name, 'organisme' => <nom du tenant>, 'role' => <libellé ou « — »>, 'lien' => route('guide.show')])` ;
  - il envoie par `TenantMailer::for(null)`.
- Modèle `user_guide`, enregistré par `GuideMailTemplate::register()` depuis `GuideServiceProvider::register` :
  - label : « Lien vers la documentation » ;
  - description : « Envoyé depuis Administration › Documentation ; {lien} est obligatoire. » ;
  - subject : « Votre documentation Octopus-ERP » ;
  - body : « Bonjour {destinataire},\n\nVotre documentation d'utilisation d'Octopus-ERP est prête : elle décrit ce que votre rôle ({role}) vous permet de faire.\n\nOuvrez-la avec ce lien (connexion requise) :\n{lien}\n\nCordialement,\n{organisme} » ;
  - variables : `destinataire`, `role`, `lien`, `organisme` ; `required: ['lien']`.

**Page admin** (composants shadcn existants), trois blocs :
- **Mot d'accueil et contact** : formulaire avec `Textarea` et `Input`.
- **Aperçu** : `Select` du rôle ou de l'utilisateur, puis `GuideDocument` avec le bandeau « Aperçu : documentation du rôle X » ou « … de Prénom Nom ».
- **Envoyer** :
  - à un utilisateur : `Select` puis bouton ;
  - à tout un rôle : `Select` puis `AlertDialog` de confirmation « Envoyer la documentation à N utilisateur(s) actif(s) du rôle X ? ».

- [ ] **Step 1 : tests** (`Queue::fake()`, `Mail::fake()`) :
  - `it('is reserved to users.manage')` : un commercial reçoit 403 sur les quatre routes ;
  - `it('previews a role from its permissions')` : un rôle personnalisé avec `crm.quotes.view` donne `preview.document` contenant la section devis factice et pas la section `crm.quotes.update` ;
  - `it('previews a user')` ;
  - `it('sends to one active user')` : `SendUserGuide` est poussé une fois et une ligne d'audit `guide.sent` contient `recipient_user_id` ;
  - `it('refuses a deactivated user')` ;
  - `it('sends to the active users of a role only')` : 2 actifs, 1 désactivé et 1 invitation donnent 2 jobs, le flash « 2 e-mail(s) mis en file. » et un audit avec `count = 2` ;
  - `it('refuses a role without active user')` ;
  - `it('cannot send to a user of another organisme')` : un `{user}` d'un autre tenant donne 404 (RLS et liaison de route) ;
  - `it('saves the settings and audits it')`, avec la validation à 2 001 caractères qui affiche « 2 000 caractères au plus. ».
- [ ] **Step 2 : tests du job** :
  - `it('mails the link with the template')` : le corps contient `route('guide.show')` et le nom du destinataire, et ne contient aucun HTML ;
  - `it('sends nothing to a user deactivated after queuing')` ;
  - `it('keeps the server text out of failures')` : suivre le test équivalent de `SendBrochure`.
- [ ] **Step 3 :** lancer et voir l'échec ; implémenter ; lancer `--filter='GuideAdminTest|SendUserGuideTest|MailTemplatesTest'` → PASS ; lint, types et build OK.
- [ ] **Step 4 : commit** `feat(core): send the user guide to a user or a whole role`.

### Task 5 : jeu de démonstration (`tms:demo:seed`)

**Files :**
- Create : `tms/app/Modules/Core/Platform/Demo/DemoData.php` (registre), `DemoContext.php`, `CoreDemo.php` (sociétés et comptes), `tms/app/Console/Commands/DemoSeed.php`, et un `<Module>/Demo/<Module>Demo.php` dans Crm, Catalogue, Admissions, Sessions, Documents, Finance, Questionnaires et Qualite (chacun déclaré dans le `boot` de son provider)
- Modify : `tms/tests/e2e/prepare.sh` : option `--demo` qui lance `tms:demo:seed` avec `TMS_DEMO_PASSWORD` et `TMS_DEMO_TOTP_SECRET` (valeurs de test e2e, dans `prepare.sh`, base e2e uniquement) ; `compose.e2e.yaml` : `TMS_SANDBOX=true` si absent
- Test : `tms/tests/Feature/Core/Platform/DemoSeedTest.php`

**Interfaces — Produces :**
- `DemoData::register(string $key, callable(DemoContext): void $seed): void` : les contributeurs sont exécutés dans l'ordre d'enregistrement ; Core enregistre `core` en premier.
- `DemoContext` :
  - `user(string $key): User`, pour les comptes `admin`, `direction`, `commercial`, `charge`, `assistant`, `responsable_das`, `formateur` et `custom` (rôle personnalisé « Chargé d'accueil », avec consultation des fiches et des sessions) ;
  - `set(string $key, mixed $value)` et `get(string $key): mixed`, qui permettent de passer des identifiants entre contributeurs sans nommer de tables.
- Commande `tms:demo:seed {--tenant=}` :
  - elle exécute `ForEachTenant` sur l'organisme désigné, ou sur l'unique organisme ;
  - hors `Sandbox::enabled()`, elle refuse avec le message « Refusé : cette instance n'est pas un bac à sable. » et le code de sortie 1 ;
  - elle est idempotente : si `DemoContext` trouve le compte `commercial@demo.test`, elle affiche « Jeu de démonstration déjà présent. » et s'arrête.
- Comptes `<clé>@demo.test`, tous actifs :
  - mot de passe tiré de `TMS_DEMO_PASSWORD`, sinon `Str::password(16)` affiché une seule fois ;
  - comptes à double authentification obligatoire : `two_factor_secret` égal à `TMS_DEMO_TOTP_SECRET`, confirmé, et seulement si la variable est présente ; sinon, avertissement « Comptes admin et direction sans 2FA : définissez TMS_DEMO_TOTP_SECRET. ».
- Contenu minimal, chaque élément passant par le service d'écriture de son module :
  - Crm : 8 entreprises fictives et 12 interlocuteurs, 6 opportunités réparties sur les étapes, 3 devis (brouillon, envoyé, accepté), 8 actions dont 2 rendez-vous de la semaine ;
  - Catalogue : 5 formations et 1 plaquette (PDF factice de `tests/Fixtures`) ;
  - Admissions : 3 candidatures, dont 1 alternance avec contrat ;
  - Sessions : 2 sessions confirmées avec séances (le formateur de démo lié à son compte), inscriptions, présences du mois passé, 1 dossier issu du devis accepté ;
  - Documents : une convention émise (rendu PDF tolérant : si Gotenberg est absent, le contributeur passe son tour et le signale) ;
  - Finance : 1 facture validée et 1 règlement ;
  - Questionnaires : une campagne à chaud avec 2 réponses ;
  - Qualite : 2 indicateurs renseignés et 1 réclamation.

- [ ] **Step 1 : tests** :
  - `it('refuses outside a sandbox')` : `config(['tms.sandbox' => false])` donne le code de sortie 1 et rien n'est créé ;
  - `it('creates one account per system role and a custom role')` ;
  - `it('fills every module')` : au moins une ligne par contributeur, vérifiée par les services publics (`Fiches`, `Trainings`…) ou par les modèles du module dans un test de ce module ;
  - `it('is idempotent')` : deux exécutions donnent le même nombre d'entreprises ;
  - `it('never stores a fixed password')` : sans `TMS_DEMO_PASSWORD`, deux organismes reçoivent des hachés différents ;
  - `it('respects module boundaries')` : `ModuleBoundariesArchTest` reste vert.
- [ ] **Step 2 :** lancer et voir l'échec ; implémenter Core, puis chaque module dans l'ordre Crm → Catalogue → Admissions → Sessions → Documents → Finance → Questionnaires → Qualite, en relançant `--filter=DemoSeedTest` après chacun.
- [ ] **Step 3 :** lancer `--filter='DemoSeedTest|ModuleBoundariesArchTest'` → PASS ; `shellcheck -x tests/e2e/prepare.sh` → OK.
- [ ] **Step 4 : commit** `feat(platform): demo data seeder for the sandbox`.

### Task 6 : test de couverture, puis sections « Prise en main » et « Administration »

**Files :**
- Create :
  - `tms/tests/Arch/UserGuideCoverageTest.php` ;
  - `tms/resources/guide/prise-en-main/*.md` (connexion et 2FA, menu et accueil, recherche, À faire, profil et mot de passe, imprimer et obtenir de l'aide) ;
  - `tms/resources/guide/administration/*.md` (utilisateurs, rôles et droits, documentation des utilisateurs, sociétés, référentiels, connecteurs, journal d'audit, paramètres et modèles d'e-mails, exports système).
- Modify : `GuideServiceProvider::boot` (enregistrement des sections Core).

**Couverture :**
- Pour chaque `$p` de `Permissions::all()` et chaque `$s` de `Permissions::scopesFor($p)` (ou `[null]` si le droit n'a pas de périmètre), il existe une section dont `requires` contient `$p`. Si `$p === requires[0]` et que la section a des `scopes`, il faut en plus que `$s` y figure.
- Le message d'échec liste les couples manquants (« sessions.seances.view / trainer »).
- Le test vérifie aussi :
  - le fichier de chaque section existe ;
  - chaque `capture:` citée existe dans `public/guide/captures/`. Ce contrôle est sauté par `->skip()` tant que la tâche 8 n'est pas faite ; la tâche 8 retire le `skip`.
  - aucun fichier ne contient de nom de droit, selon le motif `/\b[a-z]+\.[a-z_]+\.(view|update|delete|manage)\b/`.

**Règle de rédaction** (à appliquer aux tâches 6 et 7) :
- un fichier par section ;
- `# Titre` ;
- « **À quoi ça sert** » en 1 ou 2 phrases ;
- étapes numérotées, avec menus, écrans et boutons **en gras**, en recopiant exactement les libellés de l'écran (les vérifier dans `resources/js/pages`) ;
- une capture au moins par écran principal, nommée `<chapitre>-<écran>` ;
- un ou deux encadrés « > **Bon à savoir** : … » ;
- aucun nom de droit, de commande ni de chemin.
- Sources : les guides `tms/docs/*.md`, réécrits pour un non-technicien.

- [ ] **Step 1 :** écrire `UserGuideCoverageTest` → FAIL, avec la liste de tous les couples manquants.
- [ ] **Step 2 :** rédiger et enregistrer les sections Core, puis relancer : les couples `users.manage`, `roles.manage`, `companies.manage`, `references.manage`, `connectors.manage`, `audit.view`, `settings.manage` et `exports.run` ne figurent plus parmi les manques.
- [ ] **Step 3 : commit** `docs(guide): getting started and administration sections`.

### Task 7 : sections des modules

**Files :** `tms/resources/guide/<chapitre>/*.md` et l'enregistrement dans le `boot` de chaque provider (`UserGuide::register`). Chaque sous-tâche peut être confiée à un sous-agent distinct.

**Sections par module :**
- **7a, Crm et Catalogue** :
  - entreprises et interlocuteurs : consulter / modifier / supprimer et restaurer / fusionner, formations d'intérêt ;
  - opportunités et pipeline ;
  - devis : consulter, préparer et envoyer (`requires` view + update), supprimer un brouillon ;
  - actions, À faire, planning, compte rendu, équipe ;
  - chiffre d'affaires et objectifs, tableaux de bord ;
  - imports, exports, RGPD ;
  - catalogue : consulter, modifier, supprimer, plaquettes.
- **7b, Admissions** : candidatures ; données sensibles ; tests de positionnement et tests en ligne ; alternance et contrat ; champs personnalisés si un droit en dépend.
- **7c, Sessions et Documents** :
  - dossiers ; sessions et inscriptions ;
  - planning de gestion (`scopes` Own/Das/All) et « Mon planning » du formateur (`scopes` Trainer) ;
  - présences (gestion et formateur), clôture des mois, entrée anticipée ;
  - émargement en ligne ; formateurs ; salles ; livrets de suivi ;
  - documents de formation, convocations et attestations, signature en ligne.
- **7d, Finance, Questionnaires et Qualite** : à facturer et factures ; préparer ; valider et vérifier l'intégrité ; règlements ; relances ; financeurs ; questionnaires (résultats, modèles) ; Qualiopi (consulter, gérer, registres).

**Déroulé de chaque sous-tâche :**
- [ ] **Step 1 :** lancer `UserGuideCoverageTest` et noter les couples manquants du module.
- [ ] **Step 2 :** rédiger et enregistrer les sections, selon la règle de rédaction de la tâche 6.
- [ ] **Step 3 :** relancer le test : plus aucun couple manquant pour le module.
- [ ] **Step 4 : commit** `docs(guide): <module> sections`.

À la fin de la tâche 7, `UserGuideCoverageTest` est entièrement vert (hors `skip` des captures).

### Task 8 : script de captures

**Files :**
- Create : `tms/tests/e2e/guide/captures.spec.ts`, `tms/playwright.guide.config.ts` (`testDir: './tests/e2e/guide'`, viewport 1280×800, `baseURL` 8081), `tms/public/guide/captures/*.png`
- Modify :
  - `tms/package.json` : script `"guide:captures": "playwright test -c playwright.guide.config.ts"` ;
  - `tms/playwright.config.ts` : `testIgnore: ['guide/**']` ;
  - `UserGuideCoverageTest` : retirer le `skip`.

**Interfaces :**
- Consumes : les comptes `<clé>@demo.test` de la tâche 5, `TMS_DEMO_PASSWORD` et `TMS_DEMO_TOTP_SECRET` (otplib, comme `admin.spec.ts`).
- Le script contient un tableau `CAPTURES: {name: string, account: string, url: string, prepare?: (page) => Promise<void>}[]`, qui couvre chaque `capture:` citée dans `resources/guide`. Pour chaque entrée :
  1. connexion avec le compte voulu (session gardée par compte) ;
  2. `goto` ;
  3. attente de `networkidle` ;
  4. `page.screenshot({ path: 'public/guide/captures/<name>.png' })`.

- [ ] **Step 1 :** `bash tests/e2e/prepare.sh --demo`, puis `npm run guide:captures` → toutes les captures sont écrites.
- [ ] **Step 2 :** retirer le `skip`, puis lancer `--filter=UserGuideCoverageTest` → PASS.
- [ ] **Step 3 :** relire chaque capture et vérifier qu'aucune donnée réelle n'apparaît (données de démo seulement).
- [ ] **Step 4 : commit** `docs(guide): screenshots from the demo data`.

### Task 9 : documentation, vérification et PR

**Files :** `tms/docs/admin.md` (nouvelle § « Documentation des utilisateurs » et § « Jeu de démonstration » dans la partie bac à sable), `tms/docs/data-dictionary.md` (`tenants.settings.guide`), `CLAUDE.md` (bloc « Documentation par rôle (2026-12-01) »), `tms/CHANGELOG.md` (section non publiée), `tms/tests/e2e/guide-admin.spec.ts`

- [ ] **Step 1 : e2e `guide-admin.spec.ts`** :
  - l'administrateur enregistre un mot d'accueil `<b>Bienvenue</b>` ;
  - l'aperçu du rôle Formateur montre « Mon planning » et pas « Devis » ;
  - le texte `<b>Bienvenue</b>` est visible littéralement sur `/aide`.
  Lancer `npm run e2e -- guide-admin` → PASS.
- [ ] **Step 2 :** suite complète par la pile du worktree (skill `tms-worktree-tests`) : Pest, pint, phpstan → verts ; puis lint, types et build.
- [ ] **Step 3 : navigateur intégré** sur http://localhost:8080 (l'utilisateur se connecte lui-même) :
  - `/aide` ;
  - Administration › Documentation : aperçu de chaque rôle système, envoi à un utilisateur ;
  - impression (aperçu avant impression) ;
  - conformité DESIGN.md.
- [ ] **Step 4 : commit** `docs: user guide and demo data`, push, PR vers `main`, `get_status` / `bind_pr`.
