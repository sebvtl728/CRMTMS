import { type Browser, type Page, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { generate } from 'otplib';

// Screenshots of the user guide (`capture:<name>` in resources/guide), taken on the demo data:
// `bash tests/e2e/prepare.sh --demo`, then `npm run guide:captures` (playwright.guide.config.ts).
// Some captures change the data for the next ones (a quote accepted, a dossier created, records put in the trash):
// run the whole list, in order, once per fresh `prepare.sh --demo`. GUIDE_CAPTURES=<prefix>,… runs only some of them.
// Test values of the e2e database only, the same as tests/e2e/prepare.sh.
const PASSWORD = process.env.TMS_DEMO_PASSWORD ?? 'demo-e2e-octopus-2026';
const TOTP_SECRET = process.env.TMS_DEMO_TOTP_SECRET ?? 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

type Account = 'admin' | 'direction' | 'commercial' | 'charge' | 'assistant' | 'formateur';

type Capture = {
    name: string;
    /** Demo account `<account>@demo.test`, null = signed out. */
    account: Account | null;
    /** A path, or a function when it needs ids of the demo data (read once the earlier captures have run). */
    url: string | (() => string);
    /** Prepares the screen once the page is loaded (opens a dialog, fills a field…). */
    prepare?: (page: Page) => Promise<void>;
};

/** One value read from the e2e database (superuser, outside RLS: ids of the demo data only). */
function sql(query: string): string {
    const container = execFileSync(
        'docker',
        ['ps', '-q', '--filter', 'label=com.docker.compose.project=tms', '--filter', 'label=com.docker.compose.service=postgres'],
        { encoding: 'utf8' },
    ).trim();
    const value = execFileSync('docker', ['exec', container, 'psql', '-U', 'postgres', '-d', 'tms_e2e', '-Atc', query], { encoding: 'utf8' })
        .trim()
        .split('\n')[0];
    if (!value) {
        throw new Error(`No demo data for: ${query}`);
    }

    return value;
}

const q = (value: string) => `'${value.replace(/'/g, "''")}'`;
const organisation = (name: string) => sql(`select id from organisations where name = ${q(name)} and deleted_at is null`);
const person = (lastName: string) => sql(`select id from people where last_name = ${q(lastName)} order by created_at limit 1`);
const opportunity = (title: string) => sql(`select id from opportunities where title = ${q(title)}`);
const quote = (status: string) => sql(`select id from quotes where status = ${q(status)} order by number limit 1`);
const session = (kind: 'inter' | 'intra') => sql(`select id from training_sessions where kind = ${q(kind)} order by number limit 1`);
const training = (code: string) => sql(`select id from trainings where code = ${q(code)}`);
const candidature = (lastName: string) =>
    sql(`select c.id from candidatures c join people p on p.id = c.person_id where p.last_name = ${q(lastName)} order by c.created_at limit 1`);
const invoice = () => sql(`select id from invoices where status in ('validated', 'sent') order by number limit 1`);
const quoteDossier = () => sql('select id from dossiers where quote_id is not null order by number limit 1');
const interDossier = () =>
    sql(`select d.id from dossiers d join organisations o on o.id = d.account_organisation_id where o.name = ${q(HOTEL)} order by d.number limit 1`);
// The session of the day (demo): its morning signing open, a trainee entering later, a placement period.
const daySession = () => sql(`select training_session_id from attendance_sign_slots where status = 'open' order by date desc limit 1`);
const enrolmentOf = (sessionId: string, lastName: string) =>
    sql(
        `select e.id from enrolments e join people p on p.id = e.person_id where e.training_session_id = ${q(sessionId)} and p.last_name = ${q(lastName)}`,
    );
const openSlot = () => sql(`select id from attendance_sign_slots where status = 'open' order by date desc limit 1`);
const pastSlot = () => sql(`select id from attendance_sign_slots where date < current_date order by date desc limit 1`);
const alternanceDossier = () =>
    sql(`select c.dossier_id from candidatures c join people p on p.id = c.person_id where p.last_name = 'Lemaire' and c.dossier_id is not null`);
const draftInvoice = () => sql(`select id from invoices where status = 'draft' order by created_at desc limit 1`);

// Hôtel des Tilleuls: two interlocuteurs, an opportunity, the inter dossier.
const HOTEL = 'Hôtel des Tilleuls';

/** Waits for the open dialog (or sheet) and its opening animation. */
async function dialog(page: Page) {
    await page.getByRole('dialog').or(page.getByRole('alertdialog')).first().waitFor();
    await page.waitForTimeout(400);
}

async function click(page: Page, name: string | RegExp, role: 'button' | 'link' | 'tab' = 'button') {
    await page.getByRole(role, { name }).first().click();
}

/** Scrolls the first element matching $text (a heading, a card title…) to the top of the screen. */
async function scrollTo(page: Page, text: string | RegExp) {
    const target = typeof text === 'string' && text.startsWith('#') ? page.locator(text) : page.getByText(text).first();
    await target.evaluate((el) => {
        el.scrollIntoView({ block: 'start' });
        // The page header is sticky: keep the target below it.
        document.querySelectorAll('main, [data-slot="sidebar-inset"]').forEach((m) => m.scrollBy(0, -72));
        window.scrollBy(0, -72);
    });
    await page.waitForTimeout(300);
}

/** Picks a fiche in a search picker (FichePicker): types, then clicks the first result. */
async function pickFiche(page: Page, placeholder: string, text: string) {
    await page.getByPlaceholder(placeholder).fill(text);
    await page
        .getByRole('button', { name: new RegExp(text) })
        .first()
        .click();
}

/** Chooses an option of a shadcn select. */
async function choose(page: Page, trigger: string, option: string | RegExp) {
    await page.locator(trigger).click();
    await page.getByRole('option', { name: option }).first().click();
}

/** Creates an entreprise from its form (confirming a likely duplicate) and returns its id. */
async function createOrganisation(page: Page, name: string) {
    await page.goto('/crm/organisations/create');
    await page.getByLabel('Raison sociale *').fill(name);
    await click(page, 'Enregistrer');
    const confirm = page.getByRole('button', { name: 'Créer quand même' });
    await page.waitForURL(/\/crm\/organisations\/[0-9a-f-]{36}$/, { timeout: 5_000 }).catch(async () => confirm.click());
    await page.waitForURL(/\/crm\/organisations\/[0-9a-f-]{36}$/);

    return page.url().split('/').pop()!;
}

/** A small fictitious file of entreprises for the import screens. */
function importFile(): string {
    const path = join(tmpdir(), 'guide-entreprises.csv');
    writeFileSync(
        path,
        [
            'Raison sociale;Code postal;Ville;Téléphone',
            'Fromagerie des Cimes Démo;74100;Annemasse;0450000001',
            'Garage du Lac Démo;73100;Aix-les-Bains;0479000002',
            'Hôtel des Tilleuls;74000;Annecy;0450000003',
        ].join('\n'),
    );

    return path;
}

const CAPTURES: Capture[] = [
    // ── Prise en main ─────────────────────────────────────────────────────────
    { name: 'prise-en-main-connexion', account: null, url: '/login' },
    { name: 'prise-en-main-double-authentification', account: 'assistant', url: '/two-factor/setup' },
    { name: 'prise-en-main-accueil', account: 'commercial', url: '/dashboard' },
    {
        name: 'prise-en-main-menu-utilisateur',
        account: 'commercial',
        url: '/dashboard',
        prepare: async (page) => {
            await page.locator('[data-sidebar="footer"] button').first().click();
            await page.getByRole('menu').waitFor();
        },
    },
    {
        name: 'prise-en-main-recherche',
        account: 'commercial',
        url: '/dashboard',
        prepare: async (page) => {
            await page.keyboard.press('Control+k');
            await page.getByPlaceholder('Entreprise, personne, SIRET, e-mail, téléphone…').fill('Bra');
            await page.getByRole('listbox', { name: 'Résultats' }).getByRole('option').first().waitFor();
        },
    },
    { name: 'prise-en-main-a-traiter', account: 'admin', url: '/a-traiter' },
    { name: 'prise-en-main-profil', account: 'commercial', url: '/settings/profile' },
    { name: 'prise-en-main-mot-de-passe', account: 'commercial', url: '/settings/password' },
    { name: 'prise-en-main-ma-documentation', account: 'commercial', url: '/aide' },

    // ── Administration ────────────────────────────────────────────────────────
    { name: 'administration-inviter', account: 'admin', url: '/admin/users/invite' },
    { name: 'administration-utilisateurs', account: 'admin', url: '/admin/users' },
    { name: 'administration-roles', account: 'admin', url: '/admin/roles' },
    { name: 'administration-documentation', account: 'admin', url: '/admin/guide' },
    {
        name: 'administration-societe',
        account: 'admin',
        url: () => `/admin/companies/${sql('select id from companies where is_default')}/edit`,
    },
    { name: 'administration-referentiels', account: 'admin', url: '/admin/references' },
    { name: 'administration-connecteurs', account: 'admin', url: '/admin/connectors' },
    { name: 'administration-connecteur-smtp', account: 'admin', url: '/admin/connectors/smtp' },
    { name: 'administration-journal-audit', account: 'admin', url: '/admin/audit' },
    { name: 'administration-securite', account: 'admin', url: '/admin/security' },
    { name: 'administration-automatismes', account: 'admin', url: '/admin/automation' },
    { name: 'administration-modeles-emails', account: 'admin', url: '/admin/mail-templates' },
    { name: 'administration-modele-email', account: 'admin', url: '/admin/mail-templates/user_guide' },

    // ── Entreprises et interlocuteurs ─────────────────────────────────────────
    { name: 'entreprises-liste', account: 'commercial', url: '/crm/organisations' },
    { name: 'entreprises-fiche', account: 'commercial', url: () => `/crm/organisations/${organisation(HOTEL)}` },
    {
        name: 'entreprises-formulaire',
        account: 'commercial',
        url: '/crm/organisations/create',
        prepare: async (page) => {
            await page.getByLabel('Raison sociale *').fill('Fromagerie des Cimes Démo');
        },
    },
    {
        name: 'entreprises-interlocuteur',
        account: 'commercial',
        url: () => `/crm/organisations/${organisation(HOTEL)}`,
        prepare: async (page) => {
            await click(page, 'Interlocuteurs', 'tab');
            await click(page, 'Ajouter un interlocuteur');
            await dialog(page);
        },
    },
    {
        name: 'entreprises-formations-interet',
        account: 'commercial',
        url: () => `/crm/organisations/${organisation(HOTEL)}`,
        prepare: async (page) => {
            await page
                .locator('section, div')
                .filter({ hasText: /^Formations d'intérêt/ })
                .getByRole('button', { name: 'Modifier' })
                .first()
                .click();
            await dialog(page);
        },
    },
    {
        name: 'entreprises-plaquette',
        account: 'commercial',
        url: () => `/crm/organisations/${organisation(HOTEL)}`,
        prepare: async (page) => {
            await click(page, 'Envoyer une plaquette');
            await dialog(page);
        },
    },
    {
        name: 'entreprises-corbeille',
        account: 'admin',
        url: '/crm/organisations?trashed=1',
        prepare: async (page) => {
            await createOrganisation(page, 'Ancienne Société Démo');
            await click(page, 'Supprimer');
            await dialog(page);
            await page.getByRole('dialog').getByRole('button', { name: 'Supprimer' }).click();
            await page.waitForURL(/\/crm\/organisations(\?.*)?$/);
            await page.goto('/crm/organisations?trashed=1');
            await page.waitForLoadState('networkidle');
        },
    },
    {
        name: 'entreprises-fusion',
        account: 'admin',
        url: '/crm/organisations',
        prepare: async (page) => {
            const drop = await createOrganisation(page, 'Boulangerie les Epis');
            await page.goto(`/crm/merge/organisation/${organisation('Boulangerie Les Épis')}/${drop}`);
        },
    },

    // ── Opportunités ──────────────────────────────────────────────────────────
    { name: 'opportunites-pipeline', account: 'commercial', url: '/crm/opportunities/kanban' },
    { name: 'opportunites-liste', account: 'commercial', url: '/crm/opportunities' },
    { name: 'opportunites-fiche', account: 'commercial', url: () => `/crm/opportunities/${opportunity("Management des chefs d'équipe")}` },
    { name: 'opportunites-formulaire', account: 'commercial', url: () => `/crm/opportunities/${opportunity("Management des chefs d'équipe")}/edit` },
    {
        name: 'opportunites-changer-etape',
        account: 'commercial',
        url: () => `/crm/opportunities/${opportunity("Formation HACCP pour l'équipe")}`,
        prepare: async (page) => {
            await click(page, "Changer d'étape");
            await dialog(page);
        },
    },
    {
        name: 'opportunites-supprimer',
        account: 'admin',
        url: () => `/crm/opportunities/${opportunity('Accompagnement VAE')}`,
        prepare: async (page) => {
            await click(page, 'Supprimer');
            await dialog(page);
        },
    },

    // ── Devis ─────────────────────────────────────────────────────────────────
    { name: 'devis-liste', account: 'commercial', url: '/crm/quotes' },
    { name: 'devis-fiche', account: 'commercial', url: () => `/crm/quotes/${quote('sent')}` },
    { name: 'devis-formulaire', account: 'commercial', url: () => `/crm/quotes/${quote('draft')}/edit` },
    {
        name: 'devis-envoyer',
        account: 'commercial',
        url: () => `/crm/quotes/${quote('draft')}`,
        prepare: async (page) => {
            await click(page, /^Envoyer/);
            await dialog(page);
        },
    },
    {
        name: 'devis-reponse',
        account: 'commercial',
        url: () => `/crm/quotes/${quote('sent')}`,
        prepare: async (page) => {
            await click(page, 'Accepté');
            await dialog(page);
        },
    },
    {
        name: 'devis-supprimer',
        account: 'commercial',
        url: () => `/crm/quotes/${quote('draft')}`,
        prepare: async (page) => {
            await click(page, 'Supprimer');
            await dialog(page);
        },
    },

    // ── Actions et agenda ─────────────────────────────────────────────────────
    { name: 'actions-a-faire', account: 'commercial', url: '/crm/todo' },
    { name: 'actions-agenda', account: 'commercial', url: '/crm/planning' },
    // Not cited yet: actions/mes-actions-formateur.md will show it once shot on the demo data.
    { name: 'actions-formateur', account: 'formateur', url: '/crm/todo' },
    {
        name: 'actions-nouvelle-action',
        account: 'commercial',
        url: () => `/crm/organisations/${organisation(HOTEL)}`,
        prepare: async (page) => {
            await click(page, /Action$/);
            await dialog(page);
        },
    },
    {
        name: 'actions-confier',
        account: 'commercial',
        url: '/crm/todo',
        prepare: async (page) => {
            await page
                .getByRole('button', { name: /^Confier l’action/ })
                .first()
                .click();
            await dialog(page);
        },
    },
    { name: 'actions-compte-rendu', account: 'commercial', url: '/crm/report' },
    {
        name: 'actions-supprimer',
        account: 'commercial',
        url: () => `/crm/organisations/${organisation(HOTEL)}`,
        prepare: async (page) => {
            await click(page, 'Historique', 'tab');
            await page
                .getByRole('button', { name: /^Supprimer l’action/ })
                .first()
                .click();
            await dialog(page);
        },
    },
    { name: 'actions-equipe', account: 'direction', url: '/crm/todo?team=1' },

    // ── Chiffre d'affaires et tableaux de bord ────────────────────────────────
    { name: 'chiffre-d-affaires-tableau', account: 'direction', url: '/crm/revenue' },
    {
        name: 'chiffre-d-affaires-objectifs',
        account: 'direction',
        url: '/crm/revenue',
        prepare: async (page) => {
            await click(page, 'Objectifs');
            await dialog(page);
        },
    },
    { name: 'chiffre-d-affaires-tableaux-de-bord', account: 'direction', url: '/crm/dashboards' },

    // ── Imports, exports et RGPD ──────────────────────────────────────────────
    {
        name: 'imports-depot',
        account: 'commercial',
        url: '/crm/import/new',
        prepare: async (page) => {
            await page.getByRole('radio', { name: 'Entreprises' }).check();
        },
    },
    {
        name: 'imports-colonnes',
        account: 'commercial',
        url: '/crm/import/new',
        prepare: async (page) => {
            await page.getByRole('radio', { name: 'Entreprises' }).check();
            await page.locator('#file').setInputFiles(importFile());
            await click(page, 'Continuer : associer les colonnes');
            await page.waitForURL(/\/mapping$/);
        },
    },
    {
        name: 'imports-simulation',
        account: 'commercial',
        url: () => `/crm/import/${sql('select id from import_batches order by created_at desc limit 1')}/mapping`,
        prepare: async (page) => {
            await click(page, 'Continuer : analyser le fichier');
            await page.waitForURL(/\/(values|simulation|import\/[0-9a-f-]{36})$/);
            if (page.url().endsWith('/values')) {
                await click(page, 'Continuer : voir la simulation');
            }
            await page.getByText('Simulation').first().waitFor();
        },
    },
    {
        name: 'imports-exporter',
        account: 'commercial',
        url: '/crm/organisations',
        prepare: async (page) => {
            await click(page, /^Colonnes \(/);
            await dialog(page);
        },
    },
    { name: 'imports-rgpd', account: 'admin', url: '/crm/gdpr' },
    {
        name: 'imports-rgpd-fiche',
        account: 'admin',
        url: () => `/crm/people/${person('Fabre')}`,
        prepare: async (page) => {
            await page.getByRole('heading', { name: 'RGPD' }).first().scrollIntoViewIfNeeded();
        },
    },

    // ── Catalogue ─────────────────────────────────────────────────────────────
    { name: 'catalogue-liste', account: 'commercial', url: '/catalogue' },
    { name: 'catalogue-formation', account: 'commercial', url: () => `/catalogue/${training('HACCP14')}` },
    { name: 'catalogue-formulaire', account: 'direction', url: () => `/catalogue/${training('HACCP14')}/edit` },
    { name: 'catalogue-assistant', account: 'direction', url: '/catalogue/create' },
    { name: 'catalogue-plaquettes', account: 'direction', url: '/catalogue/brochures' },
    { name: 'catalogue-plaquette-formulaire', account: 'direction', url: '/catalogue/brochures/create' },
    { name: 'catalogue-supprimer', account: 'admin', url: '/catalogue' },

    // ── Candidats ─────────────────────────────────────────────────────────────
    {
        name: 'candidats-liste',
        account: 'commercial',
        url: '/admissions/candidatures',
        prepare: async (page) => {
            await click(page, 'Tous', 'tab');
            await page.waitForLoadState('networkidle');
        },
    },
    { name: 'candidats-fiche', account: 'commercial', url: () => `/admissions/candidatures/${candidature('Lemaire')}` },
    {
        name: 'candidats-nouvelle',
        account: 'commercial',
        url: '/admissions/candidatures/create',
        prepare: async (page) => {
            await pickFiche(page, 'Rechercher une personne du CRM (nom, e-mail)', 'Masson');
            await choose(page, '#training_id', /Excel perfectionnement/);
        },
    },
    {
        name: 'candidats-orientation',
        account: 'commercial',
        url: () => `/admissions/candidatures/${candidature('Benali')}`,
        prepare: (page) => scrollTo(page, '#carte-orientation'),
    },
    {
        name: 'candidats-changer-etape',
        account: 'commercial',
        url: () => `/admissions/candidatures/${candidature('Benali')}`,
        prepare: async (page) => {
            await click(page, "Changer l'étape");
            await dialog(page);
            await page.getByRole('dialog').getByRole('combobox').first().click();
            await page.getByRole('option', { name: 'Non retenu' }).click();
        },
    },
    {
        name: 'candidats-envoyer-test',
        account: 'commercial',
        url: () => `/admissions/candidatures/${candidature('Benali')}`,
        prepare: async (page) => {
            await click(page, 'Envoyer par e-mail');
            await dialog(page);
        },
    },
    {
        name: 'candidats-corriger-test',
        account: 'commercial',
        url: () => `/admissions/candidatures/${candidature('Vidal')}`,
        prepare: async (page) => {
            await click(page, /^Corriger \(/);
            await dialog(page);
        },
    },
    {
        name: 'candidats-test-pdf',
        account: 'direction',
        url: '/catalogue/brochures/create?type=positioning_test',
        prepare: async (page) => {
            await page.getByLabel('Titre *').fill('Test de positionnement Excel');
        },
    },
    {
        name: 'candidats-editeur-test',
        account: 'direction',
        url: () => `/admissions/online-tests/${sql('select id from online_tests limit 1')}/edit`,
    },
    {
        name: 'candidats-alternance',
        account: 'commercial',
        url: () => `/admissions/candidatures/${candidature('Lemaire')}`,
        prepare: (page) => scrollTo(page, '#carte-alternance'),
    },
    {
        name: 'candidats-documents-alternant',
        account: 'commercial',
        url: () => `/admissions/candidatures/${candidature('Lemaire')}`,
        prepare: (page) => scrollTo(page, "Livret d'apprentissage"),
    },
    {
        name: 'candidats-donnees-sensibles',
        account: 'direction',
        url: () => `/admissions/candidatures/${candidature('Lemaire')}`,
        prepare: (page) => scrollTo(page, '#carte-entretien'),
    },
    { name: 'candidats-corbeille', account: 'admin', url: () => `/admissions/candidatures/${candidature('Benali')}` },
    { name: 'candidats-champs-personnalises', account: 'admin', url: '/admin/custom-fields?entity=candidature' },
    { name: 'candidats-reglages-livret', account: 'admin', url: '/admin/livret-apprentissage' },
    {
        name: 'candidats-creer-dossier',
        account: 'admin',
        url: () => `/admissions/candidatures/${candidature('Lemaire')}`,
        prepare: async (page) => {
            await click(page, 'Créer le dossier');
            await dialog(page);
        },
    },

    // ── Dossiers ──────────────────────────────────────────────────────────────
    { name: 'dossiers-liste', account: 'commercial', url: '/dossiers' },
    { name: 'dossiers-fiche', account: 'admin', url: () => `/dossiers/${quoteDossier()}` },
    {
        name: 'dossiers-formulaire',
        account: 'commercial',
        url: '/dossiers/create',
        prepare: async (page) => {
            await pickFiche(page, 'Nom, ville ou SIRET (2 lettres au moins)', 'Mairie');
        },
    },
    {
        name: 'dossiers-depuis-devis',
        account: 'commercial',
        // The demo's accepted quote already has its dossier: the sent one is accepted first.
        url: () => `/crm/quotes/${quote('sent')}`,
        prepare: async (page) => {
            const id = page.url().split('/').pop();
            await click(page, 'Accepté');
            await dialog(page);
            await page.getByRole('dialog').getByRole('button', { name: 'Enregistrer' }).click();
            // Then « Passer l'opportunité en « Gagné » ? ».
            await page.getByRole('button', { name: 'Passer en « Gagné »' }).click();
            await page.getByRole('dialog').waitFor({ state: 'hidden' });
            await page.goto(`/dossiers/from-quote/${id}`);
            await page.waitForLoadState('networkidle');
        },
    },
    {
        name: 'dossiers-financement',
        account: 'commercial',
        url: () => `/dossiers/${quoteDossier()}`,
        prepare: async (page) => {
            await click(page, 'Ajouter un financement');
            await dialog(page);
        },
    },

    // ── Sessions ──────────────────────────────────────────────────────────────
    { name: 'sessions-liste', account: 'commercial', url: '/sessions' },
    { name: 'sessions-synthese', account: 'commercial', url: () => `/sessions/${session('inter')}` },
    {
        name: 'sessions-colonnes',
        account: 'commercial',
        url: '/sessions',
        prepare: async (page) => {
            await click(page, 'Colonnes');
            await page.waitForLoadState('networkidle');
        },
    },
    {
        name: 'sessions-formulaire',
        account: 'commercial',
        url: '/sessions/create',
        prepare: async (page) => {
            await choose(page, '#training_id', /Hygiène alimentaire/);
        },
    },
    {
        name: 'sessions-inscrire',
        account: 'commercial',
        url: () => `/sessions/${session('inter')}?etape=stagiaires`,
        prepare: async (page) => {
            await click(page, 'Inscrire des stagiaires');
            await dialog(page);
        },
    },
    { name: 'sessions-inscrits', account: 'commercial', url: () => `/sessions/${session('inter')}?etape=stagiaires` },
    {
        name: 'sessions-planning-individuel',
        account: 'commercial',
        url: () => `/sessions/${session('inter')}/stagiaires/${enrolmentOf(session('inter'), 'Fabre')}/suivi?onglet=agenda`,
    },
    {
        name: 'sessions-taches-notes',
        account: 'commercial',
        url: () => `/sessions/${session('inter')}`,
        prepare: async (page) => {
            await click(page, 'Ajouter une tâche');
            await page.getByLabel('Intitulé').fill('Réserver la salle et le vidéoprojecteur');
            await page.getByRole('form', { name: 'Ajouter une tâche' }).getByRole('button', { name: 'Enregistrer' }).click();
            await page.waitForLoadState('networkidle');
            await click(page, 'Ajouter une note');
            await page
                .getByRole('form', { name: 'Ajouter une note' })
                .getByRole('textbox')
                .fill('Le client souhaite un déjeuner sur place le deuxième jour.');
            await page.getByRole('form', { name: 'Ajouter une note' }).getByRole('button', { name: 'Enregistrer' }).click();
            await page.waitForLoadState('networkidle');
        },
    },

    // ── Planning et présences ─────────────────────────────────────────────────
    { name: 'planning-et-presences-planning', account: 'direction', url: '/sessions/planning' },
    { name: 'planning-et-presences-mon-planning', account: 'formateur', url: '/mon-planning' },
    {
        name: 'planning-et-presences-generer',
        account: 'commercial',
        url: () => `/sessions/${session('inter')}?etape=planning`,
        prepare: async (page) => {
            await click(page, 'Générer les séances');
            await dialog(page);
        },
    },
    {
        name: 'planning-et-presences-feuille',
        account: 'commercial',
        url: () => `/sessions/${daySession()}?etape=suivi`,
        prepare: async (page) => {
            await click(page, 'Présences');
            await dialog(page);
        },
    },
    {
        name: 'planning-et-presences-presences-formateur',
        account: 'formateur',
        url: '/mon-planning',
        prepare: async (page) => {
            await page
                .getByText(/^09:00/)
                .first()
                .click();
            await dialog(page);
        },
    },
    { name: 'planning-et-presences-cloture', account: 'direction', url: () => `/sessions/${session('inter')}?etape=suivi` },

    // ── Émargement ────────────────────────────────────────────────────────────
    { name: 'emargement-qr-code', account: 'commercial', url: () => `/sessions/emargement/${openSlot()}` },
    { name: 'emargement-qr-code-formateur', account: 'formateur', url: () => `/sessions/emargement/${openSlot()}` },
    { name: 'emargement-rattrapage', account: 'direction', url: () => `/sessions/emargement/${pastSlot()}` },
    {
        name: 'emargement-faire-entrer',
        account: 'direction',
        url: () => `/sessions/emargement/${openSlot()}`,
        prepare: (page) => scrollTo(page, 'Faire entrer ce jour-là'),
    },

    // ── Formateurs et salles ──────────────────────────────────────────────────
    { name: 'formateurs-et-salles-liste', account: 'direction', url: '/trainers' },
    {
        name: 'formateurs-et-salles-fiche',
        account: 'direction',
        url: () => `/trainers/${sql('select id from trainers order by created_at limit 1')}`,
    },
    {
        name: 'formateurs-et-salles-salles',
        account: 'admin',
        url: '/admin/sessions-settings',
        prepare: async (page) => {
            await click(page, 'Ajouter une salle');
            await page.getByLabel('Nom *').fill('Salle Mont-Blanc');
            await page.getByLabel('Capacité (places)').fill('12');
            await page.getByRole('dialog').getByRole('button', { name: 'Enregistrer' }).click();
            await page.getByRole('dialog').waitFor({ state: 'hidden' });
            await click(page, 'Ajouter une fermeture');
            await page.getByLabel('Intitulé *').fill('Fermeture de fin d’année');
            const year = new Date().getFullYear();
            await page.getByLabel('Du *').fill(`${year}-12-24`);
            await page.getByLabel('Au *').fill(`${year + 1}-01-02`);
            await page.getByRole('dialog').getByRole('button', { name: 'Enregistrer' }).click();
            await page.getByRole('dialog').waitFor({ state: 'hidden' });
            await page.waitForLoadState('networkidle');
        },
    },

    // ── Documents ─────────────────────────────────────────────────────────────
    {
        name: 'documents-bloc-dossier',
        account: 'admin',
        url: () => `/dossiers/${quoteDossier()}`,
        prepare: (page) => scrollTo(page, /^Documents$/),
    },
    {
        name: 'documents-emettre',
        account: 'admin',
        url: () => `/dossiers/${interDossier()}`,
        prepare: (page) => scrollTo(page, /^Documents$/),
    },
    {
        name: 'documents-signature',
        account: 'admin',
        url: () => `/dossiers/${quoteDossier()}`,
        prepare: async (page) => {
            await click(page, 'Demander la signature');
            await dialog(page);
        },
    },
    {
        name: 'documents-stagiaires',
        account: 'admin',
        url: () => `/sessions/${session('inter')}?etape=stagiaires`,
        prepare: (page) => scrollTo(page, /^Documents$/),
    },

    // ── Facturation ───────────────────────────────────────────────────────────
    { name: 'facturation-a-facturer', account: 'admin', url: '/finance/to-invoice' },
    { name: 'facturation-factures', account: 'admin', url: '/finance/invoices' },
    { name: 'facturation-facture', account: 'admin', url: () => `/finance/invoices/${invoice()}` },
    {
        name: 'facturation-bloc-dossier',
        account: 'admin',
        url: () => `/dossiers/${interDossier()}`,
        prepare: (page) => scrollTo(page, /^Facturation$/),
    },
    {
        name: 'facturation-avoir',
        account: 'admin',
        url: () => `/finance/invoices/${invoice()}`,
        prepare: async (page) => {
            await click(page, 'Créer un avoir');
            await page.waitForLoadState('networkidle');
        },
    },
    {
        name: 'facturation-envoyer',
        account: 'admin',
        url: () => `/finance/invoices/${invoice()}`,
        prepare: async (page) => {
            await click(page, /^Envoyer/);
            await dialog(page);
        },
    },
    {
        name: 'facturation-facture-libre',
        account: 'admin',
        url: '/finance/invoices',
        prepare: async (page) => {
            await click(page, 'Nouvelle facture libre');
            await dialog(page);
        },
    },
    { name: 'facturation-reglages', account: 'admin', url: '/finance/settings' },

    // ── Règlements et relances ────────────────────────────────────────────────
    { name: 'reglements-formulaire', account: 'admin', url: () => `/finance/payments/create?invoice=${invoice()}` },
    { name: 'reglements-liste', account: 'admin', url: '/finance/payments' },
    { name: 'reglements-a-relancer', account: 'admin', url: '/finance/reminders' },
    { name: 'reglements-relances-facture', account: 'admin', url: () => `/finance/invoices/${invoice()}` },
    { name: 'reglements-a-reverser', account: 'admin', url: '/finance/payouts' },

    // ── Financeurs ────────────────────────────────────────────────────────────
    {
        name: 'financeurs-ajouter',
        account: 'admin',
        url: '/finance/funders',
        prepare: async (page) => {
            await click(page, 'Ajouter');
            await dialog(page);
            await page.getByRole('radio', { name: 'Depuis l’annuaire' }).click();
        },
    },
    {
        name: 'financeurs-liste',
        account: 'admin',
        url: '/finance/funders',
        prepare: async (page) => {
            // A fictitious OPCO of the CRM becomes a financeur (« Fiche existante »).
            await createOrganisation(page, 'OPCO Démo Services');
            await page.goto('/finance/funders');
            await click(page, 'Ajouter');
            await dialog(page);
            await page.getByRole('radio', { name: 'Fiche existante' }).click();
            await page.getByPlaceholder('Rechercher une entreprise (nom, ville ou SIRET)…').fill('OPCO Démo');
            await page
                .getByRole('dialog')
                .getByRole('button', { name: /OPCO Démo Services/ })
                .first()
                .click();
            await page.getByRole('dialog').getByRole('button', { name: 'Ajouter', exact: true }).click();
            await page.getByRole('dialog').waitFor({ state: 'hidden' });
            await page.goto('/finance/funders');
            await page.waitForLoadState('networkidle');
        },
    },
    {
        name: 'financeurs-fiche',
        account: 'admin',
        url: '/finance/funders',
        prepare: async (page) => {
            await page.locator('main table a').first().click();
            await page.waitForURL(/\/finance\/funders\/[0-9a-f-]{36}$/);
        },
    },
    {
        name: 'financeurs-regles',
        account: 'admin',
        url: '/finance/funders',
        prepare: async (page) => {
            await page.locator('main table a').first().click();
            await page.waitForURL(/\/finance\/funders\/[0-9a-f-]{36}$/);
            await page.waitForLoadState('networkidle');
            await scrollTo(page, 'Règles de facturation');
        },
    },

    // ── Questionnaires ────────────────────────────────────────────────────────
    {
        name: 'questionnaires-session',
        account: 'admin',
        url: () => `/sessions/${session('inter')}?etape=stagiaires`,
        prepare: (page) => scrollTo(page, /^Questionnaires$/),
    },
    { name: 'questionnaires-resultats', account: 'direction', url: '/qualite/questionnaires' },
    { name: 'questionnaires-modeles', account: 'admin', url: '/admin/questionnaires' },
    {
        name: 'questionnaires-modele',
        account: 'admin',
        url: () => `/admin/questionnaires/${sql(`select id from survey_templates where kind = 'hot' and audience = 'trainee' and is_default`)}/edit`,
    },

    // ── Corbeilles (a record made for the purpose, then put in the trash) ─────
    {
        name: 'dossiers-corbeille',
        account: 'admin',
        url: '/dossiers/create',
        prepare: async (page) => {
            await pickFiche(page, 'Nom, ville ou SIRET (2 lettres au moins)', 'Mairie');
            await choose(page, '[id="lines.0.training_id"]', /Accompagnement à la VAE/);
            await click(page, 'Enregistrer');
            await page.waitForURL(/\/dossiers\/[0-9a-f-]{36}$/);
            const trashed = page.url();
            page.once('dialog', (d) => d.accept());
            await click(page, 'Mettre à la corbeille');
            await page.waitForURL((url) => url.href !== trashed);
            await page.goto(trashed);
            await page.getByText('Dans la corbeille').first().waitFor();
        },
    },
    {
        name: 'sessions-corbeille',
        account: 'admin',
        url: '/sessions/create',
        prepare: async (page) => {
            await choose(page, '#training_id', /Excel perfectionnement/);
            const start = new Date(Date.now() + 60 * 86_400_000).toISOString().slice(0, 10);
            await page.locator('#starts_on').fill(start);
            await page.locator('#ends_on').fill(start);
            await page.locator('#capacity').fill('8');
            await page.locator('#location_text').fill('12 rue des Formations, 69003 Lyon');
            await click(page, 'Enregistrer');
            await page.waitForURL(/\/sessions\/[0-9a-f-]{36}$/);
            const trashed = page.url();
            page.once('dialog', (d) => d.accept());
            await click(page, 'Mettre à la corbeille');
            await page.waitForURL((url) => url.href !== trashed);
            await page.goto(trashed);
            await page.getByText('Dans la corbeille').first().waitFor();
        },
    },

    // ── Brouillon de facture: nothing is due on the demo data, the credit note of the demo invoice serves ──
    {
        name: 'facturation-brouillon',
        account: 'admin',
        url: () => `/finance/invoices/${invoice()}`,
        prepare: async (page) => {
            await click(page, 'Créer un avoir');
            await click(page, "Préparer le brouillon d'avoir");
            await page.waitForURL((url) => !url.pathname.endsWith(invoice()));
            await page.waitForLoadState('networkidle');
        },
    },
    {
        name: 'facturation-valider',
        account: 'admin',
        // « Valider la facture » asks through the browser's own confirm, which a screenshot cannot show: the draft with its button.
        url: () => `/finance/invoices/${draftInvoice()}`,
    },

    // ── Questionnaire à chaud of the session of the day ──────────────────────
    {
        name: 'questionnaires-lancer',
        account: 'admin',
        url: () => `/sessions/${daySession()}?etape=stagiaires`,
        prepare: async (page) => {
            await scrollTo(page, /^Questionnaires$/);
            await page.getByText('Envoyer à la main').first().click();
        },
    },

    // ── Livrets, and the dossier of the alternance candidature ───────────────
    { name: 'livrets-liste', account: 'assistant', url: '/livrets' },
    {
        name: 'livrets-centre',
        account: 'assistant',
        url: () =>
            `/livrets/${sql(`select dossier_id from enrolments where id = ${q(enrolmentOf(daySession(), 'Perrin'))}`)}/${person('Perrin')}?partie=centre`,
    },
    {
        name: 'livrets-stage',
        account: 'assistant',
        url: () =>
            `/livrets/${sql(`select dossier_id from enrolments where id = ${q(enrolmentOf(daySession(), 'Perrin'))}`)}/${person('Perrin')}?partie=stage`,
    },
    {
        name: 'documents-alternance',
        account: 'admin',
        url: () => `/admissions/candidatures/${candidature('Lemaire')}`,
        prepare: async (page) => {
            // « Créer le dossier » of the admitted alternance candidate (its dialog is captured above).
            await click(page, 'Créer le dossier');
            await dialog(page);
            // Enrolled on the session of the day (same training): its company booklet opens.
            await choose(page, '#dossier-session', /Permis d'exploitation/);
            await page.getByRole('dialog').getByRole('button', { name: 'Créer le dossier' }).click();
            await page.waitForURL(/\/dossiers\/[0-9a-f-]{36}/);
            await page.waitForLoadState('networkidle');
            await scrollTo(page, /^Documents$/);
        },
    },
    {
        name: 'livrets-entreprise',
        account: 'assistant',
        url: () => `/livrets/${alternanceDossier()}/${person('Lemaire')}?partie=entreprise`,
    },

    // ── Qualité ───────────────────────────────────────────────────────────────
    { name: 'qualite-qualiopi', account: 'direction', url: '/qualite/qualiopi' },
    { name: 'qualite-indicateur', account: 'direction', url: '/qualite/qualiopi/1' },
    {
        name: 'qualite-suivi',
        account: 'admin',
        url: '/qualite/qualiopi/31',
        prepare: (page) => scrollTo(page, /^Suivi$/),
    },
    { name: 'qualite-reclamations', account: 'admin', url: '/qualite/reclamations' },
    { name: 'qualite-amelioration', account: 'admin', url: '/qualite/amelioration' },
];

// ── Runner ────────────────────────────────────────────────────────────────────

const signedIn = new Set<Account>();
const stateOf = (account: Account) => `tests/e2e/.auth/guide-${account}.json`;

/** Signs the demo account in once per run (TOTP for the roles that require it) and keeps its session. */
async function signIn(browser: Browser, account: Account) {
    if (signedIn.has(account) && existsSync(stateOf(account))) {
        return;
    }
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto('/login');
    await page.getByLabel('Adresse e-mail').fill(`${account}@demo.test`);
    await page.getByLabel('Mot de passe', { exact: true }).fill(PASSWORD);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await page.waitForURL(/\/(dashboard|two-factor-challenge|mon-planning|a-traiter)/);
    if (page.url().includes('two-factor-challenge')) {
        await page.getByLabel('Code de vérification').fill(await generate({ secret: TOTP_SECRET }));
        await page.getByRole('button', { name: /Valider|Se connecter|Vérifier/ }).click();
        await page.waitForURL((url) => !url.pathname.includes('two-factor'));
    }
    mkdirSync('tests/e2e/.auth', { recursive: true });
    await context.storageState({ path: stateOf(account) });
    await context.close();
    signedIn.add(account);
}

const only = process.env.GUIDE_CAPTURES?.split(',');

for (const capture of CAPTURES) {
    const run = only === undefined || only.some((prefix) => capture.name.startsWith(prefix)) ? test : test.skip;
    run(capture.name, async ({ browser }) => {
        if (capture.account !== null) {
            await signIn(browser, capture.account);
        }
        const context = await browser.newContext(capture.account === null ? {} : { storageState: stateOf(capture.account) });
        const page = await context.newPage();
        // A blank or broken screen must never become a screenshot.
        const errors: string[] = [];
        page.on('pageerror', (error) => errors.push(error.message));
        const response = await page.goto(typeof capture.url === 'string' ? capture.url : capture.url());
        if (response !== null && response.status() >= 400) {
            throw new Error(`${capture.name}: HTTP ${response.status()} on ${page.url()}`);
        }
        await page.waitForLoadState('networkidle');
        if (capture.prepare) {
            await capture.prepare(page);
            await page.waitForLoadState('networkidle');
        }
        await page.waitForTimeout(300);
        if (errors.length > 0) {
            throw new Error(`${capture.name}: ${errors.join(' | ')}`);
        }
        await page.screenshot({ path: `public/guide/captures/${capture.name}.png` });
        await context.close();
    });
}
