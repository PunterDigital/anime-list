import { expect, test } from '@playwright/test';

// Card 7037. E2ESeeder turns `site-stats` on; ten people have rated-e2e-show on their list.
// Other specs change lists, so no exact totals here: tests/Feature/SiteStatsTest.php has those.

test('the footer leads to the statistics of the whole site', async ({ page }) => {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));

    await page.goto('/about');
    await page.getByRole('contentinfo').getByRole('link', { name: 'Statistics' }).click();
    await expect(page).toHaveURL(/\/stats$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Statistics' })).toBeVisible();

    await expect(page.locator('[data-test="time-watched"]')).toContainText(/\d+ (year|day|hour|minute)s?/);
    await expect(page.locator('[data-test="totals"] dt')).toHaveText([
        'Episodes watched', 'Anime on AniTrack', 'Anime added to lists', 'Titles completed', 'Average score',
    ]);
    await expect(page.locator('[data-test="statuses"] li')).toHaveCount(6);
    await expect(page.locator('[data-test="scores"] li')).toHaveCount(10);
    await expect(page.locator('main')).not.toContainText('E2E Rater');

    await page.locator('[data-test="top-anime"]').getByRole('link', { name: /^\d+ Rated E2E Show/ }).click();
    await expect(page).toHaveURL(/\/anime\/rated-e2e-show$/);
    expect(errors).toEqual([]);
});

test('on a phone nothing runs off the screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 700 });
    await page.goto('/stats');
    await expect(page.getByRole('heading', { level: 1, name: 'Statistics' })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
});
