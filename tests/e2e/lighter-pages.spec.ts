import { expect, test, type Page } from '@playwright/test';

// Card 5710: Inertia visits leave out the Ziggy route list, and the browse
// filter options come once and stay in the client.

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

test('the browse filters download their studio and genre options once, not with the page', async ({ page }) => {
    const errors = collectErrors(page);
    const visits: Record<string, unknown>[] = [];
    const optionRequests: string[] = [];
    page.on('request', (request) => { if (request.url().includes('/api/anime/filters')) optionRequests.push(request.url()); });
    page.on('response', async (response) => {
        if (response.request().headers()['x-inertia'] && response.url().includes('/anime')) {
            visits.push(await response.json());
        }
    });

    const html = await (await page.goto('/anime'))!.text();
    // Guests' route list (@routes) has no admin or Horizon names.
    expect(html).toContain('"anime.show"');
    expect(html).not.toContain('Kumo Studio');
    expect(html).not.toMatch(/"(admin|horizon)\.[a-z.-]+"/);

    await page.getByRole('combobox', { name: 'Format' }).click();
    await page.getByRole('option', { name: 'TV', exact: true }).click();
    await expect.poll(() => decodeURIComponent(page.url())).toContain('filter[format]=TV');
    await expect.poll(() => visits.length).toBeGreaterThan(0);

    const props = visits[visits.length - 1].props as Record<string, unknown>;
    expect(Object.keys(props)).not.toContain('ziggy');
    expect(Object.keys(props)).not.toContain('studios');
    expect(Object.keys(props)).not.toContain('genres');

    // The options are still there after the visit.
    await page.getByRole('combobox', { name: 'Studio' }).click();
    await expect(page.getByRole('option', { name: 'Kumo Studio' })).toBeVisible();
    await page.keyboard.press('Escape');
    await page.getByRole('combobox', { name: 'Genre' }).click();
    await expect(page.getByRole('option', { name: 'Kumo Genre' })).toBeVisible();
    await page.keyboard.press('Escape');

    expect(optionRequests).toHaveLength(1);

    // Links built with route() still work on the client.
    await page.getByRole('link', { name: 'Kumo E2E Show' }).first().click();
    await expect(page).toHaveURL(/\/anime\/kumo-e2e-show$/);
    expect(errors).toEqual([]);
});

test('on a phone the filter options download when the filters are opened, and a failed download is tried again', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 800 });
    let requests = 0;
    await page.route('**/api/anime/filters', (route) => (++requests === 1 ? route.abort() : route.continue()));

    // A genre filter from the address shows before the list is there.
    await page.goto('/anime?filter[genre]=Kumo%20Genre');
    await expect(page.getByRole('link', { name: 'Kumo E2E Show' })).toBeVisible();
    await page.waitForLoadState('networkidle');
    expect(requests).toBe(0);

    await page.getByRole('button', { name: 'Filters' }).click();
    await expect(page.getByRole('combobox', { name: 'Genre' })).toHaveText('Kumo Genre');
    await expect.poll(() => requests).toBe(1);

    // Opening a list asks again after the failed download.
    await page.getByRole('combobox', { name: 'Studio' }).click();
    await expect(page.getByRole('option', { name: 'Kumo Studio' })).toBeVisible();
    expect(requests).toBe(2);
});

test('pages preconnect to the AniList image CDN', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('link[rel="preconnect"][href="https://s4.anilist.co"]')).toHaveCount(1);
});
