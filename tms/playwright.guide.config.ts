import { defineConfig } from '@playwright/test';

// Screenshots of the user guide (public/guide/captures), taken on the demo data of the e2e stack:
// run `bash tests/e2e/prepare.sh --demo` first, then `npm run guide:captures`.
export default defineConfig({
    testDir: './tests/e2e/guide',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    timeout: 90_000,
    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:8081',
        locale: 'fr-FR',
        timezoneId: 'Europe/Paris',
        viewport: { width: 1280, height: 800 },
        actionTimeout: 10_000,
        screenshot: 'only-on-failure',
        navigationTimeout: 20_000,
        // The installed Google Chrome: no browser download needed.
        channel: process.env.GUIDE_BROWSER_CHANNEL ?? 'chrome',
    },
});
