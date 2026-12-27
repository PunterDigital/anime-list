import { expect, test, type Page } from '@playwright/test';

// Card 6669. E2ESeeder has an account with a reset link that was "sent" (its token is known);
// Pest follows the link in the real email.

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

test('ask for a link: the same answer for every address, and a limit that says so', async ({ page }) => {
    const errors = collectErrors(page);

    await page.goto('/login');
    await page.getByRole('link', { name: 'Forgot password?' }).click();
    await expect(page.getByRole('heading', { name: 'Forgot your password?' })).toBeVisible();

    const answer = page.getByRole('status');
    for (const email of ['e2e@example.com', 'nobody-here@example.com']) {
        await page.locator('#email').fill(email);
        await page.getByRole('button', { name: 'Send the link' }).click();
        await expect(answer).toContainText(`If ${email} has an AniTrack account, an email with a link is on its way.`);
        await page.getByRole('button', { name: 'try again' }).click();
        await expect(page.locator('#email')).toHaveValue(email);
    }

    // Five an hour for one address.
    for (let i = 0; i < 4; i++) {
        await page.getByRole('button', { name: 'Send the link' }).click();
        await expect(answer).toBeVisible();
        await page.getByRole('button', { name: 'try again' }).click();
    }
    await page.getByRole('button', { name: 'Send the link' }).click();
    await expect(page.getByRole('alert')).toContainText('Too many tries. Please wait');
    await expect(page.locator('#email')).toHaveValue('nobody-here@example.com');

    expect(errors).toEqual([]);
});

test('use the link once, then sign in with the new password', async ({ page }, testInfo) => {
    test.skip(testInfo.retry > 0, 'The seeded link works once.');
    const errors = collectErrors(page);
    const link = '/reset-password/e2e-reset-token?email=forgetful-e2e%40example.com';

    await page.goto(link);
    await expect(page.locator('#email')).toHaveValue('forgetful-e2e@example.com');
    await expect(page.locator('#password')).toHaveAttribute('autocomplete', 'new-password');

    await page.locator('#password').fill('a-brand-new-secret');
    await page.locator('#password_confirmation').fill('something-else');
    await page.getByRole('button', { name: 'Change password' }).click();
    await expect(page.locator('#password')).toBeFocused();
    await expect(page.locator('#password-error')).toBeVisible();
    // Fixing the second box is enough to clear the message about both.
    await page.locator('#password_confirmation').fill('a-brand-new-secret');
    await expect(page.locator('#password-error')).toHaveCount(0);
    await page.getByRole('button', { name: 'Change password' }).click();

    await expect(page).toHaveURL(/\/login$/);
    await expect(page.locator('main').getByText('Your password is changed and your passkeys are removed.')).toBeVisible();
    await page.locator('#email').fill('forgetful-e2e@example.com');
    await page.locator('#password').fill('a-brand-new-secret');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);

    // Card 7109: the account had a passkey, which would sign in without the new password.
    await page.goto('/settings');
    await expect(page.getByRole('heading', { name: 'Passkeys' })).toBeVisible();
    await expect(page.getByText('Someone else\'s key')).toHaveCount(0);

    // Used up: the page offers a new one.
    await page.context().clearCookies();
    await page.goto(link);
    await page.locator('#password').fill('a-third-password-1');
    await page.locator('#password_confirmation').fill('a-third-password-1');
    await page.getByRole('button', { name: 'Change password' }).click();
    await expect(page.getByRole('alert')).toContainText('This link has expired or was already used.');
    await page.getByRole('link', { name: 'Send a new link' }).click();
    await expect(page).toHaveURL(/\/forgot-password$/);

    expect(errors).toEqual([]);
});

test('password managers find the page to change a password', async ({ request }) => {
    const response = await request.get('/.well-known/change-password', { maxRedirects: 0 });
    expect(response.status()).toBe(302);
    expect(response.headers().location).toMatch(/\/settings$/);
});
