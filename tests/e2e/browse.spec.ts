import { expect, test, type Page } from '@playwright/test';

// Cards 6708, 6709 and 6713: moods, failed requests and dropdown lists.

async function login(page: Page, email: string) {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

const card = (n: number) => ({
    id: 880000 + n, slug: `mood-${n}`, anilist_id: 880000 + n, title_romaji: `Mood Match ${n} with a long enough title for two lines`,
    title_english: null, format: 'TV', episodes: 12, cover_image_large: null, cover_image_medium: null,
    cover_image_color: null, average_score: 7, genres: [], next_airing_episode: null,
});

for (const viewport of [{ width: 390, height: 844 }, { width: 1366, height: 768 }]) {
    test.describe(`home at ${viewport.width}x${viewport.height}`, () => {
        test.use({ viewport, reducedMotion: 'reduce' });

        test('picking a mood brings its matches on screen, and the page jumps only once', async ({ page }) => {
            let release = () => {};
            const answer = new Promise<void>((resolve) => { release = resolve; });
            await page.route('**/api/discover/mood/**', async (route) => {
                await answer;
                await route.fulfill({ json: { slug: 'x', length: null, data: Array.from({ length: 24 }, (_, n) => card(n)) } });
            });
            await page.goto('/');
            const moods = page.getByRole('button', { pressed: false }).filter({ has: page.locator('.text-2xl') });
            const mood = moods.first();
            await mood.click();
            await expect(page.locator('button[aria-pressed=true]')).toHaveCount(1);

            const heading = page.getByRole('heading', { name: /finding matches/ });
            await expect(heading).toBeInViewport({ ratio: 1 });
            const next = page.getByRole('heading', { name: 'Trending this week' });
            const loading = await next.evaluate((el) => el.getBoundingClientRect().top + scrollY);
            release();
            await expect(page.getByRole('heading', { name: /: 24 matches$/ })).toBeInViewport({ ratio: 1 });
            await expect(page.getByRole('link', { name: /Mood Match 0/ })).toBeInViewport({ ratio: 0.9 });
            const loaded = await next.evaluate((el) => el.getBoundingClientRect().top + scrollY);
            expect(Math.abs(loaded - loading)).toBeLessThanOrEqual(8);

            // The icons of a row are on one line.
            const tops = await page.locator('button[aria-pressed] .text-2xl').evaluateAll((els) => els.map((el) => {
                const button = el.closest('button')!.getBoundingClientRect();
                return Math.round(el.getBoundingClientRect().top - button.top);
            }));
            expect(new Set(tops).size).toBe(1);
        });
    });
}

test('a failed search or mood says so and can be tried again', async ({ page }) => {
    let failing = true;
    await page.route(/\/api\/(search|discover)/, (route) => (failing ? route.abort() : route.fallback()));
    const failed = page.getByText("That didn't load");

    await page.goto('/');
    await page.getByPlaceholder('Search anime...').fill('cowboy');
    await expect(page.getByText('Searching...')).toBeVisible();
    await expect(failed).toBeVisible();
    await expect(page.getByText('No results found')).toHaveCount(0);
    failing = false;
    await page.getByRole('button', { name: 'Try again' }).click();
    await expect(page.getByRole('option', { name: /Cowboy Bebop/ })).toBeVisible();
    await page.getByPlaceholder('Search anime...').fill('zzzznothing');
    await expect(page.getByText('No results found')).toBeVisible();
    await expect(failed).toHaveCount(0);
    await page.keyboard.press('Escape');

    failing = true;
    await page.locator('button[aria-pressed]').first().click();
    await expect(failed).toBeVisible();
    failing = false;
    await page.getByRole('button', { name: 'Try again' }).click();
    await expect(failed).toHaveCount(0);
    await expect(page.getByRole('heading', { name: /: \d+ match(es)?$/ })).toBeVisible();

    await login(page, 'browse-e2e@example.com');
    failing = true;
    await page.goto('/welcome');
    const box = page.getByPlaceholder(/^Search Frieren/);
    await box.fill('bebop');
    await expect(failed).toBeVisible();
    failing = false;
    await page.getByRole('button', { name: 'Try again' }).click();
    await expect(page.getByRole('link', { name: /Cowboy Bebop/ })).toBeVisible();
    await box.fill('zzzznothing');
    await expect(page.getByText('No results found')).toBeVisible();
});

test('the voice actor and studio searches can be cleared when nothing matches', async ({ page }) => {
    for (const [path, title] of [['/people', 'No voice actors found'], ['/studios', 'No studios found'], ['/producers', 'No producers found']]) {
        await page.goto(`${path}?search=zzzznothing`);
        await expect(page.getByText(title!)).toBeVisible();
        await page.getByRole('button', { name: 'Clear search' }).click();
        await expect(page).toHaveURL(new RegExp(`${path}$`));
        await expect(page.getByRole('searchbox')).toHaveValue('');
    }
});

test('the playlist editor says when it is searching, found nothing or failed', async ({ page }) => {
    await login(page, 'browse-e2e@example.com');
    await page.goto('/playlists/create');
    await page.getByPlaceholder('e.g. Gundam Watch Order').fill('Search states');
    await page.getByRole('button', { name: 'Create Playlist' }).click();
    const box = page.getByPlaceholder('Search for anime to add...');
    await box.fill('zzzznothing');
    await expect(page.getByText('Searching...')).toBeVisible();
    await expect(page.getByText('No results found')).toBeVisible();

    await page.route('**/api/search?*', (route) => route.abort());
    await box.fill('cowboy');
    await expect(page.getByText("That didn't load")).toBeVisible();
    await page.unroute('**/api/search?*');
    await page.getByRole('button', { name: 'Try again' }).click();
    await page.getByRole('button', { name: /Cowboy Bebop/ }).click();
    await expect(box).toHaveValue('');
    await box.fill('cowboy');
    await expect(page.getByText('Every match is in this playlist already.')).toBeVisible();
});

/** The open list is inside the screen and the page can't slide sideways. */
async function expectOnScreen(page: Page, selector = '[data-ui=select-overlay]') {
    await expect.poll(() => page.locator(selector).evaluate((el) => {
        const { left, right, top, bottom, height } = el.getBoundingClientRect();
        return {
            fits: left >= 0 && right <= innerWidth && top >= 0 && bottom <= innerHeight && height > 60,
            sideways: document.documentElement.scrollWidth > innerWidth,
        };
    })).toEqual({ fits: true, sideways: false });
}

const LONG = 'A Studio With a Remarkably Long Name That Never Seems to End Productions and Partners';

for (const viewport of [{ width: 320, height: 568 }, { width: 390, height: 844 }, { width: 844, height: 390 }]) {
    test.describe(`lists at ${viewport.width}x${viewport.height}`, () => {
        test.use({ viewport });

        test('every filter list fits the screen, also when the studios come late', async ({ page }) => {
            let release = () => {};
            const answer = new Promise<void>((resolve) => { release = resolve; });
            await page.route('**/api/anime/filters', async (route) => {
                await answer;
                await route.fulfill({ json: {
                    genres: [{ id: 1, name: 'Action' }],
                    studios: Array.from({ length: 60 }, (_, n) => ({ id: n + 1, name: n === 3 ? LONG : `Studio ${n}` })),
                } });
            });
            await page.goto('/anime');
            await page.getByRole('button', { name: 'Filters', exact: true }).click();

            const studio = page.getByRole('combobox', { name: 'Studio' });
            await studio.click();
            await expect(page.getByText('Loading…')).toBeVisible();
            await expectOnScreen(page);
            release();
            await expect(page.getByRole('option')).toHaveCount(60);
            await expectOnScreen(page);
            const long = page.getByRole('option', { name: LONG });
            await long.scrollIntoViewIfNeeded();
            expect(await long.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);

            // A scroll, or a phone's keyboard taking half the screen, moves the list along.
            await page.evaluate(() => scrollBy(0, 40));
            await expectOnScreen(page);
            await page.setViewportSize({ width: viewport.width, height: Math.max(300, viewport.height - 200) });
            await studio.scrollIntoViewIfNeeded();
            await expect(page.getByRole('listbox')).toBeVisible();
            await page.setViewportSize(viewport);
            await page.keyboard.press('Escape');

            for (const name of ['Format', 'Status', 'Season', 'Year', 'Genre', 'Sort by']) {
                await page.getByRole('combobox', { name, exact: true }).click();
                await expectOnScreen(page);
                await page.keyboard.press('Escape');
            }
        });
    });
}

test('a year can be typed, and a letter jumps in the other lists', async ({ page }) => {
    await page.goto('/anime');
    const year = page.getByRole('combobox', { name: 'Year' });
    await year.focus();
    await page.keyboard.type('1');
    await expect(page.getByRole('searchbox', { name: 'Filter options' })).toBeFocused();
    await page.keyboard.type('998');
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/season_year(\]|%5D)=1998/);
    await expect(year).toHaveText('1998');

    const format = page.getByRole('combobox', { name: 'Format' });
    await format.focus();
    // O: OVA, then ONA. "mov": Movie, past Music.
    await page.keyboard.press('o');
    await expect(page.locator('[data-ui=select-option][data-focused]')).toHaveText('OVA');
    await page.keyboard.press('o');
    await expect(page.locator('[data-ui=select-option][data-focused]')).toHaveText('ONA');
    await page.waitForTimeout(700);
    await page.keyboard.type('mov');
    await page.keyboard.press('Enter');
    await expect(format).toHaveText('Movie');
});

test.describe('on a small phone', () => {
    test.use({ viewport: { width: 375, height: 667 } });

    test("the status menu on an anime page fits the screen and closes with Escape", async ({ page }) => {
        await login(page, 'shelf-e2e@example.com');
        await page.goto('/list');
        await page.locator('main a[href*="/anime/"]').first().click();
        const button = page.locator('main button[aria-expanded]').first();
        for (const at of ['end', 'start'] as const) {
            await button.evaluate((el, block) => el.scrollIntoView({ block }), at);
            if (at === 'start') await page.evaluate(() => scrollBy(0, -80));
            await button.click();
            await expect(page.getByRole('button', { name: 'Dropped' })).toBeInViewport({ ratio: 1 });
            await expect(page.getByRole('button', { name: 'Plan to Watch' }).last()).toBeInViewport({ ratio: 1 });
            await page.keyboard.press('Escape');
            await expect(page.getByRole('button', { name: 'Dropped' })).toHaveCount(0);
            await expect(button).toBeFocused();
        }
    });
});
