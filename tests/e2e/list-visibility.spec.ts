import { expect, test, type Browser, type Page } from '@playwright/test';

// Card 6662: "Public" on My List and in Settings saves by itself, and a guest sees the result.
const LIST = '/user/visibility-e2e/list';

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

async function guestSeesList(browser: Browser): Promise<boolean> {
    const context = await browser.newContext();
    const guest = await context.newPage();
    await guest.goto(LIST);
    await expect(guest.locator('#app')).not.toBeEmpty();
    const seen = await guest.getByText('Kumo E2E Show').count() > 0;
    await context.close();
    return seen;
}

test('the public switch saves at once on My List and in Settings', async ({ page, browser }) => {
    const errors = collectErrors(page);
    await page.goto('/login');
    await page.locator('#email').fill('visibility-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);

    await page.goto('/list');
    const share = page.getByRole('button', { name: 'Share' });
    const onList = page.getByRole('switch', { name: 'Public' });
    await expect(onList).toBeChecked();
    await expect(share).toBeVisible();
    expect(await guestSeesList(browser)).toBe(true);

    await onList.uncheck();
    await expect(share).toHaveCount(0);
    expect(await guestSeesList(browser)).toBe(false);
    await page.reload();
    await expect(onList).not.toBeChecked();

    // A failed save says so and puts the switch back.
    await page.route('**/settings/list-visibility', (route) => route.fulfill({ status: 500, body: '{}' }));
    await onList.click();
    await expect(page.getByRole('alert')).toContainText('Your list is still private');
    await expect(onList).not.toBeChecked();
    await expect(share).toHaveCount(0);
    await page.unroute('**/settings/list-visibility');

    // Settings has the same switch, without "Save Profile".
    await page.goto('/settings');
    const inSettings = page.getByRole('switch', { name: /Make my anime list public/ });
    await expect(inSettings).not.toBeChecked();
    const saved = page.waitForResponse('**/settings/list-visibility');
    await inSettings.check();
    expect((await saved).status()).toBe(200);
    expect(await guestSeesList(browser)).toBe(true);
    await page.goto('/list');
    await expect(onList).toBeChecked();
    await expect(share).toBeVisible();

    // Chrome logs the 500 this test made, and nothing else may show up.
    expect(errors.filter((error) => !error.includes('500'))).toEqual([]);
});
