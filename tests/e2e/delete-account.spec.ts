import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';

// Card 6697. The leaver-e2e account (one title, public list) closes and comes back. The erasing
// after 14 days is in Pest (AccountDeletionTest).

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

async function signIn(page: Page, email: string, password: string) {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

test('delete an account, find it gone, and bring it back', async ({ page, browser }) => {
    const errors = collectErrors(page);
    await signIn(page, 'leaver-e2e@example.com', 'password');
    await page.goto('/settings');

    const section = page.getByRole('region', { name: 'Delete account' });
    await expect(section).toContainText('For 14 days you can sign in to bring everything back');
    await expect(section.getByLabel('Your password')).toHaveCount(0);
    await section.getByRole('button', { name: 'Delete my account…' }).click();
    await expect(section).toContainText('Your list, with every score, date and note.');
    await expect(section.getByRole('link', { name: 'Export it first' })).toHaveAttribute('href', /\/list\/export$/);
    // No passkey on this account, so none is offered.
    await expect(section.getByRole('button', { name: /passkey/ })).toHaveCount(0);

    // You can still turn back.
    await section.getByRole('button', { name: 'Keep my account' }).click();
    await expect(section.getByLabel('Your password')).toHaveCount(0);

    await section.getByRole('button', { name: 'Delete my account…' }).click();
    await section.getByLabel('Your password').fill('wrong');
    await section.getByRole('button', { name: 'Delete my account', exact: true }).click();
    await expect(section.getByText('The password is incorrect.')).toBeVisible();
    await expect(section.getByLabel('Your password')).toBeFocused();
    await section.getByLabel('Your password').fill('password');
    await section.getByRole('button', { name: 'Delete my account', exact: true }).click();

    await expect(page).toHaveURL(/\/login$/);
    await expect(page.locator('main').getByText(/Your account is closed\. Changed your mind\? Sign in before \w+ \d+, \d{4}/)).toBeVisible();
    await expect(page.getByRole('navigation').getByRole('link', { name: 'Login' })).toBeVisible();

    const guest = await (await browser.newContext()).newPage();
    expect((await guest.goto('/user/leaver-e2e'))?.status()).toBe(404);
    expect((await guest.goto('/user/leaver-e2e/list'))?.status()).toBe(404);
    await guest.context().close();

    // Signing in doesn't open it by itself: it asks.
    await page.locator('#email').fill('leaver-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Bring your account back?' })).toBeVisible();
    await expect(page.getByRole('navigation').getByRole('link', { name: 'Login' })).toBeVisible();
    await page.getByRole('button', { name: 'Bring my account back' }).click();
    await expect(page).toHaveURL(/\/list$/);
    await expect(page.getByText('Kumo E2E Show').first()).toBeVisible();
    expect((await page.goto('/user/leaver-e2e'))?.status()).toBe(200);

    expect(errors).toEqual([]);
});

test('an admin is told why not', async ({ page }) => {
    const errors = collectErrors(page);
    await signIn(page, 'e2e-admin@example.com', 'e2e-password');
    await page.goto('/settings');
    const section = page.getByRole('region', { name: 'Delete account' });
    await expect(section).toContainText('This account is an admin.');
    await expect(section.getByRole('button')).toHaveCount(0);

    expect(errors).toEqual([]);
});

// Card 6933.
test('an account that an admin deletes can only be downloaded', async ({ page, browser }) => {
    const errors = collectErrors(page);
    await signIn(page, 'e2e-admin@example.com', 'e2e-password');
    await page.goto('/admin/users');
    await page.getByPlaceholder('Search by name').fill('removed-e2e');
    await expect(page.getByRole('row')).toHaveCount(2);
    await page.getByRole('button', { name: 'Delete', exact: true }).click();
    await expect(page.locator('[data-test="delete-warning"]')).toContainText('is erased in 14 days');
    await page.getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(page.getByText(/Removed E2E's account is closed, and everything in it is erased on \w+ \d+, \d{4}\. We've emailed them/)).toBeVisible();

    const theirs = await (await browser.newContext()).newPage();
    const theirErrors = collectErrors(theirs);
    await signIn(theirs, 'removed-e2e@example.com', 'password');
    await expect(theirs.getByRole('heading', { name: 'Your account is being deleted' })).toBeVisible();
    await expect(theirs.getByRole('button', { name: 'Bring my account back' })).toHaveCount(0);
    const [download] = await Promise.all([
        theirs.waitForEvent('download'),
        theirs.getByRole('link', { name: 'Download my data' }).click(),
    ]);
    expect(download.suggestedFilename()).toBe('anitrack-data.json');
    const data = JSON.parse(readFileSync(await download.path(), 'utf8'));
    expect(data.list[0].title).toBe('Kumo E2E Show');
    await theirs.goto('/list');
    await expect(theirs).toHaveURL(/\/login/);

    expect(theirErrors).toEqual([]);
    expect(errors).toEqual([]);
    await theirs.context().close();
});

test('the privacy policy promises the erasing only where people have the button', async ({ page }) => {
    const errors = collectErrors(page);
    const erased = page.getByText('a daily job permanently erases your account', { exact: false });
    const old = page.getByText('your data will be soft-deleted and may be permanently removed after a reasonable retention period', { exact: false });

    await page.goto('/privacy');
    await expect(erased).toBeVisible();
    await expect(page.getByText('Last updated: December 26, 2026')).toBeVisible();
    await expect(page.getByText('Settings, then "Delete account" at the bottom', { exact: false })).toBeVisible();
    await expect(old).toHaveCount(0);

    // Card 7037: a line about /stats, with its own flag.
    const totals = page.getByText('Work out site-wide totals', { exact: false });
    await expect(totals).toBeVisible();

    // Both flags are on for everyone in E2E: switch them off in the page data.
    await page.route('**/privacy', async (route) => {
        const response = await route.fetch();
        const body = await response.text();
        expect(body).toContain('"account-deletion":true');
        expect(body).toContain('"site-stats":true');
        await route.fulfill({
            response,
            body: body.replace('"account-deletion":true', '"account-deletion":false').replace('"site-stats":true', '"site-stats":false'),
        });
    });
    await page.goto('/privacy');
    await expect(old).toBeVisible();
    await expect(page.getByText('Last updated: December 26, 2026')).toBeVisible();
    await expect(page.getByText('from the email address of the account', { exact: false })).toBeVisible();
    await expect(erased).toHaveCount(0);
    await expect(totals).toHaveCount(0);
    await expect(page.getByText(/14 days|erased/)).toHaveCount(0);

    expect(errors).toEqual([]);
});
