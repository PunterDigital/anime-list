import { expect, test, type Page } from '@playwright/test';

// Sign-up, sign-in and Settings forms (cards 6687 and 6689).

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

async function signIn(page: Page, email: string) {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(email.startsWith('e2e@') ? 'e2e-password' : 'password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

test('sign-up: rules up front, errors clear as you type, and a capital in the email is fine', async ({ page }) => {
    const errors = collectErrors(page);
    const id = Date.now();

    await page.goto('/register');
    await expect(page.getByText('At least 8 characters.')).toBeVisible();
    for (const [field, value] of Object.entries({
        name: 'name', username: 'username', email: 'email', password: 'new-password', password_confirmation: 'new-password',
    })) {
        await expect(page.locator(`#${field}`)).toHaveAttribute('autocomplete', value);
    }

    await page.locator('#name').fill('Alex');
    await page.locator('#username').fill('bad name!');
    await page.locator('#email').fill(`Sam.${id}@Example.com`);
    const password = page.locator('#password');
    await password.fill('Password1');
    await page.locator('#password_confirmation').fill('Password1');

    // Both boxes have a show button.
    await page.getByRole('button', { name: 'Show password' }).first().click();
    await expect(password).toHaveAttribute('type', 'text');

    await page.getByRole('button', { name: 'Sign Up' }).click();
    const nameError = page.getByText('Username may only contain letters, numbers, hyphens, and underscores.');
    const passwordError = page.getByText('This password is one of the first that people guess.', { exact: false });
    await expect(nameError).toBeVisible();
    await expect(passwordError).toBeVisible();
    await expect(page.getByText('must be lowercase')).toHaveCount(0);

    // The first field with an error has the focus and names its error; typing takes it away.
    const username = page.locator('#username');
    await expect(username).toBeFocused();
    await expect(username).toHaveAttribute('aria-describedby', /username-error/);
    await username.fill(`alex_${id}`);
    await expect(nameError).toHaveCount(0);
    await expect(passwordError).toBeVisible();
    await password.fill('a-long-test-password-1');
    await expect(passwordError).toHaveCount(0);
    await page.locator('#password_confirmation').fill('a-long-test-password-1');
    await page.getByRole('button', { name: 'Sign Up' }).click();
    await expect(page).not.toHaveURL(/\/register/);

    await page.goto('/settings');
    await expect(page.locator('#settings-email')).toHaveValue(`sam.${id}@example.com`);

    // Another "Alex" can save Settings.
    await page.locator('#settings-name').fill('E2E User');
    await page.getByRole('button', { name: 'Save Profile' }).click();
    await expect(page.getByText('Profile updated successfully.').first()).toBeVisible();

    // A failed save goes to the field, which was off screen.
    await page.locator('#settings-username').fill('e2e-user');
    await page.getByRole('button', { name: 'Save Profile' }).click();
    await expect(page.getByText('The username has already been taken.')).toBeInViewport();
    await expect(page.locator('#settings-username')).toBeFocused();

    expect(errors).toEqual([]);
});

test('sign-in: too many tries shows a message on the form and keeps what was typed', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/login');

    // What App\Support\TooManyTries answers after the redirect (Pest covers the server's side;
    // really using up the limit would lock out the other specs, which share this address).
    const message = 'Too many tries. Please wait 42 seconds and try again.';
    const current = JSON.parse(await page.locator('script[data-page="app"]').textContent() ?? '{}');
    await page.route('**/login', (route) => route.request().method() !== 'POST' ? route.fallback() : route.fulfill({
        status: 200,
        headers: { 'X-Inertia': 'true', Vary: 'X-Inertia' },
        contentType: 'application/json',
        body: JSON.stringify({ ...current, props: { ...current.props, errors: { throttle: message } } }),
    }));

    await page.locator('#email').fill('someone@example.com');
    await page.locator('#password').fill('my-typed-password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page.getByRole('alert')).toHaveText(message);
    await expect(page.locator('#email')).toHaveValue('someone@example.com');
    await expect(page.locator('#password')).toHaveValue('my-typed-password');
    await expect(page.locator('iframe')).toHaveCount(0);

    expect(errors).toEqual([]);
});

test('sign-in: "Keep me signed in" survives the session, and only when ticked', async ({ page, context }) => {
    const errors = collectErrors(page);
    const dropSession = async () => {
        const keep = (await context.cookies()).filter((cookie) => cookie.name.startsWith('remember_web'));
        await context.clearCookies();
        await context.addCookies(keep);
    };

    await page.goto('/login');
    await expect(page.getByLabel('Keep me signed in')).not.toBeChecked();
    await expect(page.locator('#email')).toHaveAttribute('autocomplete', /email/);
    await expect(page.locator('#password')).toHaveAttribute('autocomplete', 'current-password');
    await signIn(page, 'e2e@example.com');
    await dropSession();
    await page.goto('/settings');
    await expect(page).toHaveURL(/\/login/);

    await page.locator('#email').fill('E2E@Example.com');
    await page.locator('#password').fill('e2e-password');
    await page.getByLabel('Keep me signed in').check();
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).toHaveURL(/\/settings/);
    await dropSession();
    await page.goto('/settings');
    await expect(page.locator('#settings-email')).toHaveValue('e2e@example.com');

    expect(errors).toEqual([]);
});
