import { expect, test, type Page } from '@playwright/test';

// Card 6679: home's "Continue watching" row. Seeded: watcher-e2e with the flag on.
const CODE = /\/build\/assets\/ContinueWatchingRow-[^/]+\.js/;

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

test('home shows what you are watching, with +1 that moves nothing', async ({ page }) => {
    const errors = collectErrors(page);
    const code: string[] = [];
    page.on('request', (request) => { if (CODE.test(request.url())) code.push(request.url()); });

    // A guest has no row and doesn't download its code.
    await page.goto('/');
    await page.waitForLoadState('networkidle');
    await expect(page.getByRole('heading', { name: "I'm in the mood for…" })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Continue watching' })).toHaveCount(0);
    expect(code).toEqual([]);

    await page.goto('/login');
    await page.locator('#email').fill('watcher-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await page.goto('/');

    const row = page.locator('[data-test="continue-watching"]');
    const cards = row.getByRole('listitem');
    // Card 8020: the text for visitors isn't for members.
    await expect(page).toHaveTitle('Discover — AniTrack');
    await expect(page.getByRole('heading', { name: 'What is an anime tracker?' })).toHaveCount(0);
    await expect(cards).toHaveText([/Continue E2E Newer/, /Continue E2E Older/]);
    await expect(row).not.toContainText('Planned');
    // The page doesn't move when the row's code arrives.
    const height = (await row.locator('> div').boundingBox())!.height;
    const natural = await row.locator('ul').evaluate((el) => el.getBoundingClientRect().height);
    expect(natural).toBeLessThanOrEqual(height);
    expect(height - natural).toBeLessThan(12);

    await cards.nth(1).getByRole('button', { name: 'One more episode of Continue E2E Older' }).click({ clickCount: 2 });
    await expect(cards.nth(1)).toContainText('5 / 12');
    await expect(cards).toHaveText([/Continue E2E Newer/, /Continue E2E Older/]);

    // The last episode: it stays in its place and offers a score.
    await cards.nth(0).getByRole('button').click({ clickCount: 2 });
    await expect(cards.nth(0)).toContainText('12 / 12');
    await page.getByRole('alert').filter({ hasText: 'Completed' }).getByRole('button', { name: 'Add a score' }).click();
    await expect(page.getByRole('dialog', { name: 'Edit Entry' })).toBeVisible();
    await page.keyboard.press('Escape');

    // Next visit: only what is still being watched, and picks without a score say what they are.
    await page.reload();
    await expect(cards).toHaveText([/Continue E2E Older/]);
    await expect(cards).toContainText('5 / 12');
    await expect(page.getByRole('heading', { name: 'Popular picks' })).toBeVisible();
    await expect(page.getByText("Tuned to the titles you've rated.")).toHaveCount(0);

    // Phones.
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(cards.getByRole('button')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);

    expect(errors).toEqual([]);
});
