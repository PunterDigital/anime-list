import { expect, test, type Page } from '@playwright/test';
import { changeProps } from './pageProps';

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

const PATH = '/anime/cowboy-bebop';
const phone = { width: 390, height: 844 };

// Cards 6671 and 6690.
test('the info box says what the numbers are', async ({ page }) => {
    const errors = collectErrors(page);
    await changeProps(page, PATH, (props) => Object.assign(props.anime, {
        average_score: 9, popularity: 1_002_349, format: 'TV', episodes: 28, season: 'FALL', season_year: 2023,
        status: 'RELEASING', studios: [{ id: 1, name: 'Madhouse', slug: null, is_animation_studio: true, is_main: true }],
    }));
    await page.goto(PATH);
    const box = page.locator('aside');
    await expect(box.getByText('AniList score')).toBeVisible();
    await expect(box.locator('div', { hasText: /^\s*9\.0\s*\/ 10\s*$/ }).first()).toBeVisible();
    await expect(box.getByText('On 1,002,349 AniList lists')).toBeVisible();
    await expect(box).not.toContainText('#');
    await expect(page.locator('[data-test="anime-kind"]')).toHaveText('TV · 28 episodes · Fall 2023 · Madhouse');
    await expect(page.locator('[data-test="anime-facts"]')).toBeHidden();
    expect(errors).toEqual([]);
});

test('a phone shows score, episodes and status on the first screen', async ({ page }) => {
    await page.setViewportSize(phone);
    await changeProps(page, PATH, (props) => Object.assign(props.anime, { average_score: 9, episodes: 28, status: 'FINISHED' }));
    await page.goto(PATH);
    const facts = page.locator('[data-test="anime-facts"]');
    await expect(facts).toHaveText('9.0 28 episodes · Finished');
    await expect(facts).toBeInViewport();
});

test('what is not known is left out', async ({ page }) => {
    await page.setViewportSize(phone);
    await changeProps(page, PATH, (props) => Object.assign(props.anime, {
        average_score: null, episodes: null, status: 'NOT_YET_RELEASED', format: 'MOVIE', season: null, season_year: null, studios: [],
    }));
    await page.goto(PATH);
    await expect(page.locator('[data-test="anime-facts"]')).toHaveText('Not Yet Aired');
    await expect(page.locator('[data-test="anime-kind"]')).toHaveText('MOVIE');
});

test('the franchise shows format and year, and which entry this page is', async ({ page }) => {
    const entry = { slug: 'mob-psycho-100', title_english: null, cover_image_medium: null, average_score: null, is_current: false };
    await changeProps(page, PATH, (props) => {
        props.seasons = [
            { ...entry, id: 1, title_romaji: 'JUJUTSU KAISEN 0', format: 'MOVIE', year: 2021, episodes: 1 },
            { ...entry, id: 2, title_romaji: 'JUJUTSU KAISEN', format: 'TV', year: 2020, episodes: 24, is_current: true },
            { ...entry, id: 3, title_romaji: 'JUJUTSU KAISEN Season 4', format: null, year: null, episodes: null },
        ];
    });
    await page.goto(PATH);
    await page.getByRole('button', { name: 'Franchise' }).click();
    const entries = page.locator('[data-test="franchise-entry"]');
    await expect(entries).toHaveText([
        /^\s*MOVIE · 2021\s*JUJUTSU KAISEN 0\s*1 episode\s*$/,
        /^\s*TV · 2020\s*This page\s*JUJUTSU KAISEN\s*24 episodes\s*$/,
        /^\s*JUJUTSU KAISEN Season 4\s*$/,
    ]);
    await expect(page.getByText('Currently watching')).toHaveCount(0);
});

// Card 6717.
test('entries on Top 100 can be told apart on a phone', async ({ page }) => {
    const titles = [
        'Attack on Titan Season 2', 'Attack on Titan Season 3', 'Attack on Titan Season 3 Part 2',
        'Attack on Titan Final Season THE FINAL CHAPTERS Special 1', 'Attack on Titan Final Season THE FINAL CHAPTERS Special 2',
    ];
    await page.setViewportSize(phone);
    for (const path of ['/top', '/top/popular']) {
        await changeProps(page, path, (props) => titles.forEach((title, i) => Object.assign(props.anime[i], {
            title_english: title, average_score: 9.1, bayesian_score: 9.1, popularity: 1_002_349, status: 'RELEASING',
        })));
        await page.goto(path);
        const cut = await page.locator('[data-test="top-title"]').evaluateAll((els) => els.slice(0, 5)
            .filter((el) => el.scrollHeight > el.clientHeight + 1 || el.scrollWidth > el.clientWidth)
            .map((el) => el.textContent));
        expect(cut).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(phone.width);
    }
    await page.setViewportSize({ width: 1280, height: 800 });
    await expect(page.getByText('Airing', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('RELEASING')).toHaveCount(0);
});

test('a title without a score has no "your score", and a dash on My List', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#email').fill('tracker-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await page.goto('/anime/track-e2e-second');
    await expect(page.getByText('/ 12')).toBeVisible();
    await expect(page.getByText('your score')).toHaveCount(0);
});

test('a public list shows a dash for a title without a score', async ({ page }) => {
    await changeProps(page, '/user/far-e2e/list', (props) => props.entries.forEach((entry: object) => Object.assign(entry, { score: 0, display_score: 0 })));
    await page.goto('/user/far-e2e/list');
    await page.getByRole('button', { name: 'Table' }).click();
    await expect(page.locator('[data-test="entry-score"]').first()).toHaveText('—');
});

test('the import bar says its percentage from 0%', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#email').fill('tracker-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);

    let processed = 0;
    await page.route('**/import/upload', (route) => route.fulfill({ json: { token: 't', total: 100, entries: [], counts: { new: 100, on_list: 0, look_up: 0, not_found: 0 } } }));
    await page.route('**/import/confirm', (route) => route.fulfill({ json: { status: 'queued', token: 't' } }));
    await page.route('**/import/status*', (route) => route.fulfill({ json: { status: 'processing', processed, total: 100 } }));
    await page.goto('/import');
    await page.locator('input[type="file"]').setInputFiles({ name: 'list.xml', mimeType: 'text/xml', buffer: Buffer.from('<x/>') });
    await page.getByRole('button', { name: /^Import 100/ }).click();

    const bar = page.getByRole('progressbar');
    for (processed of [0, 2]) {
        const label = bar.getByText(`${processed}%`, { exact: true });
        await expect(label).toBeVisible();
        const [outer, inner] = [await bar.boundingBox(), await label.boundingBox()];
        expect(inner!.x).toBeGreaterThanOrEqual(outer!.x);
        expect(inner!.x + inner!.width).toBeLessThanOrEqual(outer!.x + outer!.width);
        // Inside its own box too, not clipped by it.
        expect(await label.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
    }
});

// Card 6691.
test('dates say only what is known, and aired episodes are not "TBA"', async ({ page }) => {
    const errors = collectErrors(page);
    const episode = { title: null, runtime_minutes: 24 };
    await changeProps(page, PATH, (props) => Object.assign(props.features, { 'episodes-tab': true }) && Object.assign(props.anime, {
        aired: { label: 'Airs', text: 'July 2027' },
        status: 'RELEASING',
        trailer_url: null,
        episodes: null,
        episodes_total: 1180,
        episodes_list: [
            { ...episode, number: 62, air_date: null, status: 'aired' },
            { ...episode, number: 1147, air_date: '2025-10-05T12:00:00+00:00', status: 'aired' },
            { ...episode, number: 1181, air_date: '2026-12-27T12:00:00+00:00', status: 'upcoming' },
            { ...episode, number: 1182, air_date: null, status: 'unknown' },
        ],
    }));
    await page.goto(PATH);
    await expect(page.locator('[data-test="aired"]')).toHaveText(/^\s*Airs\s*July 2027\s*$/);

    await page.getByRole('button', { name: 'Episodes', exact: true }).click();
    await expect(page.getByText('2 of 1,180 episodes listed')).toBeVisible();
    await expect(page.getByText('Oct 5, 2025').filter({ visible: true })).toBeVisible();
    await expect(page.getByText('Sun, Dec 27').filter({ visible: true })).toBeVisible();
    await expect(page.getByText('TBA')).toHaveCount(1);
    await expect(page.locator('main').getByText('Score', { exact: true })).toHaveCount(0);
    expect(errors).toEqual([]);
});
