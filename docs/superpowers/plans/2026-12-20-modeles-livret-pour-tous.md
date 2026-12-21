# Booklet templates for every trainee: plan

**Spec:** `docs/superpowers/specs/2026-12-20-modeles-livret-pour-tous-design.md`. Executed inline, TDD, one final review of the whole branch. Local commits only.

## Decisions the spec leaves open

- `Templates\BookletKind` (enum `alternance|centre`) holds what differs: filled parts, signers, fields, default titles. Nothing else tests a kind by its string.
- `BookletTemplates::resolve(list<training id>, kind)` is the only place that applies formation, then DAS, then default, in a fixed number of queries.
- `Booklets\BookletSubject` tells the kind of a parcours (apprentice of the contract or not), its training and its header; the opening and the PDF of both kinds read it.
- A field of the other kind in a text is refused at the save; a copy to the other kind turns `{apprenti}` into `{stagiaire}` (and back).
- A trainee's legal representative comes from his candidature (registry in `Sessions\Public\Paperwork`); without candidature, the screen says where to type it.
- The group page is for the trainees outside alternance: an apprentice's tutor and company are not in the room.

## Delivery 1: templates and PDF of the centre

1. Migration `2027_02_28_000005`: `kind` on templates, links and booklets, `follow_up_template_das`, default centre template. Test: `BookletTemplateKindsTest`.
2. `BookletKind`, `TemplateParts`, `BookletText`, `BookletTemplates` (kind, DAS, resolve, copy), controller, preview. Tests: parts, signers and fields refused per kind; priority (archived, DAS changed); copy; pages.
3. Screens: choice of the kind, « À qui sert ce modèle », list by kind, block of the training page.
4. `CentrePdf` laid out by the template. Tests: default adds the cover only; order, annexes, hidden parts; an apprentice's centre PDF unchanged.

## Delivery 2: opening of one trainee

1. `BookletSubject`, `OpeningParties`, `BookletOpening`, `OpeningAnswering`, `OpeningArchive`, e-mails, alerts by kind. Tests: adult, minor, link, on site, visa, archive, switch to Alternance before and after a signature, cancelled enrolment, alerts.
2. `BookletView` and the screens.

## Delivery 3: opening of a group

1. `Opening\GroupOpening` (rows, send, visa) and its controller; signing one after the other. Tests: missing address, one failure does not stop the others, no leak, scope, bounded queries.
2. Screens, documentation, final review, check on screen.
