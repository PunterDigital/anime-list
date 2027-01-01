import { expect, test, type CDPSession, type Page } from '@playwright/test';

// Card 6695: passkeys you can tell apart, offered in the email field, and a token copy that
// says it worked. On http://localhost, as passkeys.spec.ts explains.
const port = Number(process.env.E2E_PORT ?? 8765);
test.use({ baseURL: `http://localhost:${port}` });

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

async function virtualAuthenticator(cdp: CDPSession): Promise<string> {
    const { authenticatorId } = await cdp.send('WebAuthn.addVirtualAuthenticator', {
        options: {
            protocol: 'ctap2',
            transport: 'internal',
            hasResidentKey: true,
            hasUserVerification: true,
            isUserVerified: true,
            automaticPresenceSimulation: true,
        },
    });
    return authenticatorId;
}

async function signUp(page: Page) {
    const id = Date.now();
    await page.goto('/register');
    await page.locator('#name').fill('Key Holder');
    await page.locator('#username').fill(`keys${id}`);
    await page.locator('#email').fill(`keys${id}@example.com`);
    await page.locator('#password').fill('a-long-test-password-1');
    await page.locator('#password_confirmation').fill('a-long-test-password-1');
    await page.getByRole('button', { name: 'Sign Up' }).click();
    await expect(page).not.toHaveURL(/\/register/);
    return `keys${id}@example.com`;
}

test('passkeys are named by browser and device, can be renamed, and are offered in the email field', async ({ page }) => {
    const errors = collectErrors(page);
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    const first = await virtualAuthenticator(cdp);
    const email = await signUp(page);

    await page.goto('/settings');
    const add = async () => {
        await page.getByLabel('Current password for the new passkey').fill('a-long-test-password-1');
        await page.getByRole('button', { name: 'Add passkey' }).click();
    };
    const rows = page.getByRole('listitem').filter({ has: page.getByRole('button', { name: /^Rename/ }) });
    await add();
    await expect(rows).toHaveCount(1);
    await expect(rows.first()).toContainText(/Chrome on (Mac|Linux|Windows)/);
    await expect(rows.first()).toContainText('Not used yet');

    // A second one, on another key, gets another name.
    const { credentials } = await cdp.send('WebAuthn.getCredentials', { authenticatorId: first });
    await cdp.send('WebAuthn.removeVirtualAuthenticator', { authenticatorId: first });
    const second = await virtualAuthenticator(cdp);
    await add();
    await expect(rows).toHaveCount(2);
    await expect(rows.filter({ hasText: /Chrome on \w+ \(2\)/ })).toHaveCount(1);

    // Rename it, from the keyboard.
    await rows.filter({ hasText: '(2)' }).getByRole('button', { name: /^Rename/ }).click();
    const name = page.getByLabel(/^New name for Chrome on/);
    await expect(name).toBeFocused();
    await name.fill('Spare key');
    await page.keyboard.press('Enter');
    await expect(rows.filter({ hasText: 'Spare key' })).toHaveCount(1);
    await expect(name).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Rename Spare key' })).toBeFocused();

    // Signed out, with the first key: the virtual authenticator picks the passkey that the
    // browser offers in the email field, so nothing is pressed here.
    await cdp.send('WebAuthn.removeVirtualAuthenticator', { authenticatorId: second });
    await page.context().clearCookies();
    await page.goto('/login?redirect=/settings');
    await expect(page.locator('#email')).toHaveAttribute('autocomplete', /webauthn$/);
    await page.goto('/');
    const again = await virtualAuthenticator(cdp);
    await cdp.send('WebAuthn.addCredential', { authenticatorId: again, credential: credentials[0]! });
    await page.goto('/login?redirect=/settings');
    await expect(page).toHaveURL(/\/settings$/);
    await expect(page.locator('#settings-email')).toHaveValue(email);
    await expect(rows.filter({ hasText: /Chrome on/ })).toContainText('Last used');

    expect(errors).toEqual([]);
});

test('a browser without passkeys in suggestions sees no change', async ({ page }) => {
    const errors = collectErrors(page);
    const asked: string[] = [];
    page.on('request', (request) => {
        if (request.url().includes('/passkeys/')) asked.push(request.url());
    });
    await page.addInitScript(() => {
        PublicKeyCredential.isConditionalMediationAvailable = async () => false;
    });

    await page.goto('/login');
    await expect(page.getByRole('button', { name: 'Sign in with a passkey' })).toBeVisible();
    await page.locator('#email').fill('e2e@example.com');
    await page.locator('#password').fill('e2e-password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    expect(asked).toEqual([]);
    expect(errors).toEqual([]);
});

test('copying a new API token says so', async ({ page, context }) => {
    const errors = collectErrors(page);
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.goto('/login');
    await page.locator('#email').fill('far-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);

    await page.goto('/settings');
    await page.getByPlaceholder('e.g. Chrome Extension — Work Laptop').fill('Copy test');
    // Card 7145: a wrong password makes no token, and the right one makes one that can read only.
    await page.getByLabel('Current password for the new token').fill('wrong');
    await page.getByRole('button', { name: 'Create Token' }).click();
    await expect(page.locator('[data-test="new-token"] [role="alert"]')).toBeVisible();
    // Chrome logs the 422 itself.
    expect(errors.splice(0)).toHaveLength(1);
    await page.getByLabel('Current password for the new token').fill('password');
    await page.getByRole('button', { name: 'Create Token' }).click();
    const token = await page.locator('code').filter({ hasText: /^\d+\|/ }).textContent();
    // The second one copies the address for AI apps.
    await page.getByRole('button', { name: 'Copy', exact: true }).first().click();
    await expect(page.getByRole('button', { name: 'Copied', exact: true })).toBeVisible();
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(token);
    await expect(page.getByRole('button', { name: 'Copy', exact: true })).toHaveCount(2);
    await expect(page.getByText('Copy test')).toHaveCount(2);
    await expect(page.getByText(/Can read your list · Created .* · Ends /)).toBeVisible();

    // Card 7140: what the browser remembers of this page can't be read, and Back after signing out asks for the login.
    expect(await page.evaluate(() => window.history.state.page instanceof ArrayBuffer)).toBe(true);
    await page.getByRole('link', { name: 'developer docs' }).click();
    await expect(page).toHaveURL(/\/developers$/);
    await page.goBack();
    await expect(page.getByRole('heading', { name: 'API Tokens' })).toBeVisible();
    await expect(page.getByText(token!)).toHaveCount(0);

    expect(errors).toEqual([]);
});
