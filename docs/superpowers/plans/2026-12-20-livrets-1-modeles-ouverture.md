# Livrets, étape 1 : modèles par formation et ouverture signée - Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans (inline, one final fresh review). Steps use checkbox (`- [ ]`) syntax.

**Goal:** each training prints its own apprenticeship booklet, and the booklet is opened by one online signature per signer.

**Architecture:** templates live in Sessions (`Booklets/Templates/`), the PDF is assembled part by part from the template (or from the copy frozen in the booklet). The opening (`Booklets/Opening/`) keeps one row per signer, which is also his link; the code mechanics are shared with `LinkSigning`.

**Tech Stack:** Laravel 12, Inertia/React, PostgreSQL RLS, Pest, Gotenberg.

**Spec:** `docs/superpowers/specs/2026-12-20-livrets-modeles-design.md` (§ 5, 6, 11, 12, 15.1, 16).

## Global Constraints

- French UI; DESIGN.md tokens, no `font-medium`, no uppercase; every table `tenant_id` + RLS + `BelongsToTenant`; migrations from `2027_02_28_000001`, run with `pgsql_owner`.
- No HTML typed by users: texts are escaped by Blade, with `#` headings, `-` lists and `{fields}` converted by the server.
- Token kept as sha256 only, code HMAC 10 min / 5 tries / 1 per minute, same 404 for every invalid link.
- A booklet in progress keeps its look: the default template is built from today's settings, in today's order.
- Sessions never imports Admissions (`ModuleBoundariesArchTest`).

## Rulings taken in the plan

- Existing annexes stay in the `admissions` storage area (`booklet/<id>.pdf`), new files go there too: no file moves during an update.
- The company's signer is a field of the alternance contract (`employer_signer_person_id`, a person of the CRM, the tutor allowed). Empty: the checklist says so.
- « À traiter » counts openings **sent** and unfinished 30 days after the start of the contract, so that booklets already running raise nothing (spec § 16).
- The summary lists the parts without page numbers: Gotenberg merges PDFs whose pages are numbered separately, as today.

## Review Focus

- A template edited or archived after a booklet was signed: the signed text and its annexes must still print.
- Tutor replaced after signing: the new tutor signs, the former signature stays archived.
- The tutor also signs for the company: one link, both sets of texts.
- Parent and apprentice with the same e-mail: two links, two codes.
- Minor without a legal representative's e-mail: the opening is sent to the others, the gap is shown.

### Task 1: Templates (tables, service, take-over of the settings)

**Files:** migration `2027_02_28_000001_create_follow_up_templates.php`; `Sessions/Booklets/Templates/{BookletTemplate,BookletTemplates,TemplateParts}.php`; test `tests/Feature/Sessions/Booklets/BookletTemplatesTest.php`.

**Produces:**
- `BookletTemplates::default(): BookletTemplate` (created on first read when missing), `forTraining(?string $trainingId): BookletTemplate`, `save(?BookletTemplate, array $data, User): BookletTemplate`, `duplicate(BookletTemplate, User): BookletTemplate`, `archive(BookletTemplate)`, `addFile(BookletTemplate, string $title, UploadedFile)`, `addLogo`, `removeFile`.
- `TemplateParts::TYPES` = `text, pdf, partners, team, pathway, planning, commitment, months, grid, visits`; `TemplateParts::validate(array): list<Part>`; a Part is `{id, type, title, enabled, body?, file?, size?, signers?}`; `signers` ⊂ `trainee, legal, tutor, employer`.

- [ ] Tests: default carries the former team, note and annexes in today's order; a training uses its template, else the default; one template per training (linking moves it); duplicate copies the parts, not the trainings; the default cannot be archived; a commitment needs a text and a signer; another organisme's training is refused; a file used by a frozen booklet is not deleted.
- [ ] Run (fail), implement, run (pass), commit.

### Task 2: Screens « Modèles de livret »

**Files:** `Sessions/Booklets/Templates/BookletTemplateController.php`, `routes/sessions.php` (`livrets/modeles`, `can:admissions.settings`), pages `sessions/booklet-templates/{index,edit}.tsx`, sidebar, redirect from `/admin/livret-apprentissage`; removal of `Admissions/Booklet/BookletSettings*` and `admin/booklet.tsx`; tests moved.

- [ ] Tests: right required; create, edit, duplicate, archive, files; former address redirected; preview PDF with sample data.
- [ ] Run (fail), implement, run (pass), commit.

### Task 3: The PDF follows the template

**Files:** `Sessions/Booklets/CompanyPdf.php`, `Templates/BookletText.php` (`html(string $body, array $fields): HtmlString`), blade `apprenticeship-booklet.blade.php` split by part, `ApprenticeshipHeader` (no more team, note, annexes).

- [ ] Tests: order, hidden part, titles, fields replaced and escaped (`<script>` typed), PDF part merged at its place, logos; the default prints what it printed before (`CompanyPdfTest` stays green).
- [ ] Run (fail), implement, run (pass), commit.

### Task 4: Grid pasted from Word, module families

**Files:** `Catalogue/Competences.php` (+ `preview`), `TrainingController::competencesPreview`, `pages/catalogue/form.tsx`; `ReferenceList::ModuleFamily`, migration `2027_02_28_000002`, `TrainingModule.family_id`, `ApprenticeshipHeader` modules grouped by family.

- [ ] Tests: « ACTIVITE TYPE 1 : … », « Compétence 1 - … », a line without dash is a skill; duplicates listed with their lines; former text still parsed; family saved, printed, protected by `ReferenceUsage`.
- [ ] Run (fail), implement, run (pass), commit.

### Task 5: The opening (service)

**Files:** migration `2027_02_28_000003`; `Sessions/Booklets/Opening/{FollowUpBooklet,Commitment,BookletOpening,OpeningMail,SendOpeningLink}.php`; `Booklets/SigningCode.php` extracted from `LinkSigning`; `employer_signer_person_id` in `Admissions/Alternance/*`.

**Produces:** `BookletOpening::state($dossierId, $personId): array` (checklist, signers, visa), `send(..., ?string $signer, User)`, `signOnSite`, `paper`, `visa`, `refresh` (template up to date), `find(string $token): ?Commitment`.

- [ ] Tests: freeze at the first sending; refresh refused once signed; signers by template and age; tutor = company signer → one row covering both; resend closes the former token; same e-mail → two rows; tutor replaced → a new row asked, the former kept; visa refused until all have signed.
- [ ] Run (fail), implement, run (pass), commit.

### Task 6: Public page, trainer's panel, archive

**Files:** `Opening/PublicOpeningController.php` (`livret-ouverture/{token}`), `public/booklet-opening.tsx`, sub-tab « Ouverture » (`components/sessions/booklet-opening.tsx`), `Opening/ArchiveOpening.php` (PDF + sha256 + copies by e-mail).

- [ ] Tests: information shown per signer (the tutor never sees the family's data), every document ticked before signing, code rules, error reported, signed PDF archived at the visa and served from its archive.
- [ ] Run (fail), implement, run (pass), commit.

### Task 7: Automations, « À traiter », GDPR, docs

- [ ] Tests: reminders at 7 and 14 days; « À traiter » after 30 days; anonymisation, merge and export cover both tables; architecture tests.
- [ ] Data dictionary, `docs/sessions.md`, `docs/admissions.md`, guide, module notes, CHANGELOG.
- [ ] Pint, phpstan, types, eslint, build; final review; fixes.
