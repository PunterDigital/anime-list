import { expect, test, type Page } from '@playwright/test';

// Card 6405: the list entry dialog's code downloads when someone opens it. A slow download
// says so straight away, and a failed one can be tried again.
const CODE = /\/build\/assets\/ListEntryModal-[^/]+\.js/;

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

test('the list entry dialog downloads when it is opened, and a failed download can be tried again', async ({ page }) => {
    const errors = collectErrors(page);
    const requests: string[] = [];
    page.on('request', (request) => { if (CODE.test(request.url())) requests.push(request.url()); });

    await page.goto('/login');
    await page.locator('#email').fill('shelf-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);

    await page.goto('/anime/kumo-e2e-show');
    const open = page.getByRole('button', { name: 'Add to List' });
    await expect(open).toBeVisible();
    await page.waitForLoadState('networkidle');
    expect(requests).toEqual([]);

    // The first download is slow and then fails.
    let fail = () => {};
    const held = new Promise<void>((resolve) => { fail = resolve; });
    await page.route(CODE, async (route) => {
        await held;
        await route.abort();
    });
    await open.click();
    await expect(page.getByText('Loading…')).toBeVisible();
    expect(errors).toEqual([]);
    fail();
    await expect(page.getByRole('alert')).toContainText("This didn't load");

    // Escape gives up; nothing is left over the page.
    await page.keyboard.press('Escape');
    await expect(page.locator('[data-test="list-entry-loading"]')).toHaveCount(0);

    await open.click();
    await expect(page.getByRole('alert')).toBeVisible();
    await page.unroute(CODE);
    await page.getByRole('button', { name: 'Try again' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add to List' });
    await expect(dialog.getByRole('button', { name: 'Close' })).toBeFocused();
    await expect(page.locator('[data-test="list-entry-loading"]')).toHaveCount(0);

    // Closing it gives focus back to the button on the page, not to the old "Try again".
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(open).toBeFocused();

    // Chrome logs the two downloads this test broke, and nothing else may show up.
    expect(errors.filter((error) => !error.includes('ERR_FAILED'))).toEqual([]);
});
