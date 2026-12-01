import { expect, test } from '@playwright/test';
import { existsSync } from 'node:fs';

// Runs after admin.spec.ts (same stack, one worker): reuses the administrator session it saved.
const ADMIN_STATE = 'tests/e2e/.auth/admin.json';
const WELCOME = '<b>Bienvenue</b>';

test('documentation: welcome text, preview of the trainer role, text shown literally on /aide', async ({ browser }) => {
    expect(existsSync(ADMIN_STATE), 'run admin.spec.ts first (it signs the administrator in)').toBe(true);
    const context = await browser.newContext({
        storageState: ADMIN_STATE,
        locale: 'fr-FR',
        timezoneId: 'Europe/Paris',
        viewport: { width: 1400, height: 1000 },
    });
    const page = await context.newPage();

    await page.goto('/admin/guide');
    await page.getByLabel("Mot d'accueil").fill(WELCOME);
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.getByText("Mot d'accueil enregistré.")).toBeVisible();

    // The preview of a role shows only what its rights allow.
    await page.getByLabel("Documentation d'un rôle").click();
    await page.getByRole('option', { name: 'Formateur', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Aperçu : documentation du rôle Formateur' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Mon planning' }).first()).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Devis', exact: true })).toHaveCount(0);

    // The welcome text is plain text: the tag is not interpreted.
    await page.goto('/aide');
    await expect(page.getByText(WELCOME)).toBeVisible();
    await expect(page.locator('b', { hasText: 'Bienvenue' })).toHaveCount(0);

    await context.close();
});
