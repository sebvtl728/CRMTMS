import { expect, test, type APIRequestContext, type BrowserContext } from '@playwright/test';
import { existsSync } from 'node:fs';

// Runs after admin.spec.ts (same stack, one worker): reuses the administrator session it saved.
const ADMIN_STATE = 'tests/e2e/.auth/admin.json';

/** A form post as the signed-in user (CSRF from the XSRF-TOKEN cookie). */
async function send(context: BrowserContext, request: APIRequestContext, url: string, data: Record<string, unknown>): Promise<void> {
    const xsrf = (await context.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
    const response = await request.post(url, {
        data,
        headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf), 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
    });
    expect(response.ok(), `${url}: ${response.status()}`).toBe(true);
}

test('a ticked export column adds its criterion to the entreprises filters, reset clears them', async ({ browser }) => {
    expect(existsSync(ADMIN_STATE), 'run admin.spec.ts first (it signs the administrator in)').toBe(true);
    const context = await browser.newContext({ storageState: ADMIN_STATE, locale: 'fr-FR', timezoneId: 'Europe/Paris' });
    const page = await context.newPage();
    await page.goto('/crm/organisations');

    await send(context, page.request, '/crm/organisations', { name: 'E2E Colonnes Lyon', city: 'Lyon', postal_code: '69003' });
    await send(context, page.request, '/crm/organisations', { name: 'E2E Colonnes Bourg', city: 'Bourg-en-Bresse', postal_code: '01000' });
    await page.goto('/crm/organisations');

    const criteria = page.getByRole('group', { name: 'Critères des colonnes cochées' });
    const reset = page.getByRole('button', { name: 'Réinitialiser les filtres' });
    await expect(reset).toBeDisabled();

    // « Taille » is not a default column: ticking it brings its criterion, unticking removes it.
    await expect(criteria.getByText('Taille', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: /^Colonnes/ }).click();
    await page.getByRole('dialog').getByLabel('Taille', { exact: true }).check();
    await page.getByRole('button', { name: 'Terminé' }).click();
    await expect(criteria.getByRole('combobox', { name: 'Taille' })).toBeVisible();
    await page.screenshot({ path: 'test-results/organisation-column-filters.png', fullPage: true });

    // A default column (Ville) filters by « contient ».
    await criteria.getByLabel('Ville').fill('lyon');
    await expect(page.getByRole('link', { name: 'E2E Colonnes Bourg' }).first()).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'E2E Colonnes Lyon' }).first()).toBeVisible();
    await expect(page).toHaveURL(/city=lyon/);

    // Postal code by prefix.
    await criteria.getByLabel('Ville').fill('');
    await criteria.getByLabel('Code postal').fill('01');
    await expect(page.getByRole('link', { name: 'E2E Colonnes Lyon' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'E2E Colonnes Bourg' }).first()).toBeVisible();

    // Reset clears every criterion, the ticked columns stay.
    await expect(reset).toBeEnabled();
    await reset.click();
    await expect(page).not.toHaveURL(/postal_code=/);
    await expect(criteria.getByLabel('Code postal')).toHaveValue('');
    await expect(page.getByRole('link', { name: 'E2E Colonnes Lyon' }).first()).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Colonnes Bourg' }).first()).toBeVisible();
    await expect(criteria.getByRole('combobox', { name: 'Taille' })).toBeVisible();
    await expect(reset).toBeDisabled();

    // Unticking the column removes its criterion.
    await page.getByRole('button', { name: /^Colonnes/ }).click();
    await page.getByRole('dialog').getByLabel('Taille', { exact: true }).uncheck();
    await page.getByRole('button', { name: 'Terminé' }).click();
    await expect(criteria.getByRole('combobox', { name: 'Taille' })).toHaveCount(0);

    await context.close();
});
