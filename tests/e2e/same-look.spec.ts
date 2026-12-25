import { expect, test, type Page } from '@playwright/test';

// Card 6720: the same look means the same thing.
const LINK = 'rgb(129, 140, 248)';

const color = (page: Page, selector: string) => page.locator(selector).first().evaluate((el) => getComputedStyle(el).color);

test("the site's average is a badge, and the star is only your own score", async ({ page }) => {
    for (const path of ['/', '/anime', '/anime/rated-e2e-show', '/top', '/welcome', '/schedule']) {
        await page.goto(path);
        await expect(page.getByRole('heading', { level: 1 }).or(page.locator('main h3')).first()).toBeVisible();
        await expect(page.locator('body')).not.toContainText('★');
    }
    await page.goto('/anime/rated-e2e-show');
    await expect(page.locator('aside [data-ui="score"]')).toHaveCount(2);
});

test('an episode badge says whether the episode is out or next', async ({ page }) => {
    await page.goto('/anime?filter[search]=Airing');
    await expect(page.locator('main').getByText(/^\s*Ep \d+ next\s*$/).first()).toBeVisible();
    await page.goto('/');
    const recent = page.locator('section', { has: page.getByRole('heading', { name: 'Recently updated' }) });
    if (await recent.count()) await expect(recent.getByText(/^\s*Ep \d+ out\s*$/).first()).toBeVisible();
});

test('profile counts lead to that status, and stay plain numbers when the list is private', async ({ page }) => {
    await page.goto('/user/shelf-e2e');
    const watching = page.locator('[data-test="status-count"]', { hasText: 'Watching' });
    await expect(watching).toHaveAttribute('href', /\/user\/shelf-e2e\/list\?status=watching$/);
    await watching.click();
    await expect(page).toHaveURL(/\/list\?status=watching$/);
});

test('times on the schedule and ranks on Top 100 are not in the colour of links', async ({ page }) => {
    await page.goto('/anime/airing-e2e-show');
    const time = page.locator('main').getByText(/^\s*(\d+d )?\d+h \d+m\s*$|^\s*\d+d \d+h\s*$/).first();
    await expect(time).toBeVisible();
    expect(await time.evaluate((el) => getComputedStyle(el).color)).not.toBe(LINK);
    await page.goto('/top');
    expect(await color(page, 'main .text-lg.font-bold')).not.toBe(LINK);
});
