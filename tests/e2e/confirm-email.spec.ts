import { expect, test, type Browser, type Page } from '@playwright/test';
import { createHash, createHmac } from 'node:crypto';
import { readFileSync } from 'node:fs';

// Card 7150. The flag is only on during this file: every other spec signs up without a link.
// E2E sends no email, so the spec makes the link itself; EmailProofTest reads it from the email.

const PASSWORD = 'a-long-e2e-secret';

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

async function signIn(page: Page, email: string, password: string) {
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

async function setFlag(browser: Browser, baseURL: string, status: 'everyone' | 'nobody') {
    const page = await browser.newPage({ baseURL });
    await page.goto('/login');
    await signIn(page, 'e2e-admin@example.com', 'e2e-password');
    const answer = await page.evaluate(async (status) => {
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)![1]);
        const response = await fetch('/admin/features/email-verification', {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
            body: JSON.stringify({ status }),
        });
        return response.status;
    }, status);
    expect(answer).toBe(200);
    await page.close();
}

/** What App\Support\EmailProof::link() makes. */
function link(userId: number, email: string): string {
    const key = process.env.APP_KEY ?? readFileSync('.env', 'utf8').match(/^APP_KEY=(\S+)/m)![1];
    const path = `/verify-email/${userId}/${createHash('sha256').update(email).digest('hex')}?expires=${Math.floor(Date.now() / 1000) + 3600}`;
    return `${path}&signature=${createHmac('sha256', key).update(path).digest('hex')}`;
}

test.beforeAll(({ browser }, testInfo) => setFlag(browser, testInfo.project.use.baseURL!, 'everyone'));
test.afterAll(({ browser }, testInfo) => setFlag(browser, testInfo.project.use.baseURL!, 'nobody'));

test('sign up, keep a list, confirm the address, change it', async ({ page }, testInfo) => {
    const errors = collectErrors(page);
    const name = `confirm_e2e_${testInfo.retry}`;
    const email = `confirm-e2e-${testInfo.retry}@example.com`;

    await page.goto('/register');
    await page.locator('#name').fill('Confirm E2E');
    await page.locator('#username').fill(name);
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(PASSWORD);
    await page.locator('#password_confirmation').fill(PASSWORD);
    await page.locator('form button[type="submit"]').click();
    await expect(page.getByRole('heading', { name: 'Check your email' })).toBeVisible();
    await expect(page.getByText(email)).toBeVisible();

    await page.getByRole('link', { name: 'Go to login' }).click();
    await expect(page).toHaveURL(/\/login/);
    await signIn(page, email, PASSWORD);

    await page.goto('/settings');
    const notice = page.locator('[data-test="email-proof"]');
    await expect(notice).toContainText(email);
    await page.goto('/verify-email');
    await expect(page.getByRole('heading', { name: 'Check your email' })).toBeVisible();
    await page.getByRole('button', { name: 'Send a new link' }).click();
    await expect(page.getByText('We sent a new link.').first()).toBeVisible();

    const userId = await page.evaluate(() => JSON.parse(document.querySelector('script[data-page="app"]')!.textContent!).props.auth.user.id as number);
    await page.goto(link(userId, email));
    await page.goto('/settings');
    await expect(page.getByRole('heading', { name: 'Settings' })).toBeVisible();
    await expect(notice).toHaveCount(0);

    // A new address waits for its own link.
    const next = `next-${email}`;
    await page.locator('#settings-email').fill(next);
    await page.locator('#profile-current-password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Save Profile' }).click();
    await expect(notice).toContainText(next);
    await expect(page.locator('#settings-email')).toHaveValue(email);
    await page.goto(link(userId, next));
    await expect(page.locator('#settings-email')).toHaveValue(next);
    await expect(notice).toHaveCount(0);

    expect(errors).toEqual([]);
});

test('an address that has an account gets the same page', async ({ page }) => {
    await page.goto('/register');
    await page.locator('#name').fill('Somebody');
    await page.locator('#username').fill('somebody_else_e2e');
    await page.locator('#email').fill('e2e@example.com');
    await page.locator('#password').fill(PASSWORD);
    await page.locator('#password_confirmation').fill(PASSWORD);
    await page.locator('form button[type="submit"]').click();
    await expect(page.getByRole('heading', { name: 'Check your email' })).toBeVisible();
    await expect(page.getByText('e2e@example.com')).toBeVisible();
});

test('an account from before needs no link', async ({ page }) => {
    await page.goto('/login');
    await signIn(page, 'mcp-e2e@example.com', 'password');
    await page.goto('/settings');
    await expect(page.getByRole('heading', { name: 'Settings' })).toBeVisible();
    await expect(page.locator('[data-test="email-proof"]')).toHaveCount(0);
});
