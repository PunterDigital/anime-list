import { chromium, expect, test, type BrowserContext, type Page } from '@playwright/test';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import keys from '../../chrome-extension/keys.json' with { type: 'json' };

// Card 7098: the built extension in a real Chromium. Runs with E2E_EXTENSION=1 only, after
// `npm run build:dev` in chrome-extension (extension-ci.yml; a release build only talks to anitrack.app): the headless shell of the other specs
// can't load extensions.
const popup = `chrome-extension://${keys.stable.id}/src/popup/index.html`;

let context: BrowserContext;

test.beforeEach(async () => {
    const extension = resolve('chrome-extension/dist');
    context = await chromium.launchPersistentContext(mkdtempSync(join(tmpdir(), 'anitrack-extension-')), {
        channel: 'chromium',
        // Another copy of the browser, when Playwright's own doesn't start.
        executablePath: process.env.E2E_CHROMIUM,
        args: [`--disable-extensions-except=${extension}`, `--load-extension=${extension}`],
    });
});

test.afterEach(() => context.close());

/** Presses the button in the popup, and gives the window that Chrome opens for it. */
async function pressSignIn(page: Page, baseURL: string): Promise<Page> {
    await page.getByRole('button', { name: 'Advanced settings' }).click();
    await page.getByLabel('Server').fill(baseURL);
    const opened = context.waitForEvent('page');
    await page.getByRole('button', { name: 'Sign in with AniTrack' }).click();
    return opened;
}

test('the extension is approved on the site, works, and is ended in Settings', async ({ baseURL }) => {
    test.setTimeout(120_000);
    const page = await context.newPage();
    await page.goto(popup);
    await expect(page.locator('input[type="password"], input[type="email"]')).toHaveCount(0);

    // Card 7170: plain http only to your own machine.
    await page.getByRole('button', { name: 'Advanced settings' }).click();
    await page.getByLabel('Server').fill('http://example.com');
    await page.getByRole('button', { name: 'Sign in with AniTrack' }).click();
    await expect(page.getByRole('alert')).toContainText('has to start with https://');
    await page.getByRole('button', { name: 'Use anitrack.app' }).click();
    await expect(page.getByLabel('Server')).toHaveValue('https://anitrack.app');
    await expect(page.getByRole('button', { name: 'Use anitrack.app' })).toHaveCount(0);
    await page.reload();

    // Signed out on the site: sign in first, then the question.
    const first = await pressSignIn(page, baseURL!);
    await first.getByLabel('Email').fill('mcp-e2e@example.com');
    await first.getByLabel('Password', { exact: true }).fill('password');
    await first.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(first.getByRole('heading', { name: 'Connect the AniTrack extension to your account?' })).toBeVisible();
    await expect(first.getByText('mcp-e2e@example.com')).toBeVisible();
    await first.getByRole('link', { name: 'Cancel' }).click();
    await expect(page.getByRole('alert')).toContainText('You were not signed in');

    // Closing the window says the same.
    await page.reload();
    const second = await pressSignIn(page, baseURL!);
    await second.getByRole('button', { name: 'Approve' }).waitFor();
    await second.close();
    await expect(page.getByRole('alert')).toContainText('You were not signed in');

    // Signed in by now: one click.
    await page.reload();
    const third = await pressSignIn(page, baseURL!);
    await third.getByRole('button', { name: 'Approve' }).click();
    await expect(page.getByText('@mcp-e2e')).toBeVisible();

    const site = await context.newPage();
    site.on('dialog', (dialog) => dialog.accept());
    await site.goto(`${baseURL}/settings`);
    const token = site.locator('li', { hasText: 'Chrome Extension' });
    await expect(token).toHaveCount(1);
    await token.getByRole('button', { name: 'Revoke' }).click();
    await expect(token).toHaveCount(0);

    // The next request is refused, and the popup is back at the button.
    await page.reload();
    await expect(page.getByRole('button', { name: 'Sign in with AniTrack' })).toBeVisible();

    // "Sign out" ends the token as well.
    const fourth = await pressSignIn(page, baseURL!);
    await fourth.getByRole('button', { name: 'Approve' }).click();
    await expect(page.getByText('@mcp-e2e')).toBeVisible();
    await page.getByRole('button', { name: 'Sign out' }).click();
    await expect(page.getByRole('button', { name: 'Sign in with AniTrack' })).toBeVisible();
    await site.reload();
    await expect(token).toHaveCount(0);
});
