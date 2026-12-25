import { expect, test, type Page } from '@playwright/test';
import { addDays, localDateIn, mondayOf, zoneLabel } from '../../resources/js/lib/timeZones';

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

type Slot = { episode: number; airs_at: string; title?: string; score?: number };

/** Opens /schedule at a fixed moment with these shows, whatever day the test runs on. */
async function openSchedule(page: Page, now: string, mondays: [string, string], slots: Slot[], path = '/schedule') {
    await page.clock.install({ time: new Date(now) });
    await page.route((url) => url.pathname === '/schedule', async (route) => {
        const response = await route.fetch();
        const html = (await response.text()).replace(
            /(<script[^>]*data-page="app"[^>]*>)([\s\S]*?)(<\/script>)/,
            (_, open: string, json: string, close: string) => {
                const data = JSON.parse(json);
                Object.assign(data.props, {
                    server_now: Date.parse(now),
                    firstMonday: mondays[0],
                    lastMonday: mondays[1],
                    slots: slots.map(({ episode, airs_at, title, score }, id) => ({
                        id,
                        episode,
                        airs_at,
                        anime: {
                            id,
                            slug: 'cowboy-bebop',
                            title_romaji: title ?? `Show ${episode}`,
                            title_english: null,
                            cover_image_medium: null,
                            average_score: score ?? null,
                        },
                    })),
                });
                return open + JSON.stringify(data).replace(/</g, '\\u003c') + close;
            },
        );
        await route.fulfill({ response, body: html });
    });
    await page.goto(path);
}

/** What the page shows: each day with its episodes and times. */
const shown = (page: Page) => page.locator('[data-day]').evaluateAll((days) => Object.fromEntries(days.map((day) => [
    (day as HTMLElement).dataset.day,
    [...day.querySelectorAll('a')].map((a) => a.textContent!.match(/EP (\d+).*?(\d\d:\d\d [AP]M)/s)!.slice(1).join(' ')),
])));

test('the airing schedule renders this week and next without console errors', async ({ page }) => {
    const errors = collectErrors(page);

    for (const week of [0, 1]) {
        const response = await page.goto(`/schedule?week=${week}`);
        expect(response?.status()).toBe(200);
        await expect(page.locator('[data-day]')).toHaveCount(7);
    }

    // my_list is ignored for guests rather than failing.
    expect((await page.goto('/schedule?my_list=1'))?.status()).toBe(200);
    expect(errors).toEqual([]);
});

// Card 6663: the times were local, the days were UTC's.
const AIRINGS: Slot[] = [
    { episode: 1, airs_at: '2026-12-20T16:00:00+00:00' }, // Monday 01:00 in Tokyo
    { episode: 2, airs_at: '2026-12-21T09:00:00+00:00' }, // Monday 01:00 in Los Angeles
    { episode: 3, airs_at: '2026-12-25T02:00:00+00:00' }, // still the 24th in Los Angeles
    { episode: 4, airs_at: '2026-12-28T07:30:00+00:00' }, // Sunday 23:30 in Los Angeles
];
for (const { timezoneId, label, days, today } of [
    {
        timezoneId: 'America/Los_Angeles',
        label: 'Times in Los Angeles (GMT-8)',
        days: { '2026-12-21': ['2 01:00 AM'], '2026-12-24': ['3 06:00 PM'], '2026-12-27': ['4 11:30 PM'] },
        today: '2026-12-24',
    },
    {
        timezoneId: 'Asia/Tokyo',
        label: 'Times in Tokyo (GMT+9)',
        days: { '2026-12-21': ['1 01:00 AM', '2 06:00 PM'], '2026-12-25': ['3 11:00 AM'] },
        today: '2026-12-25',
    },
]) {
    test.describe(timezoneId, () => {
        test.use({ timezoneId });

        test('every show is under its own local day', async ({ page }) => {
            const errors = collectErrors(page);
            await openSchedule(page, '2026-12-24T22:00:00Z', ['2026-12-21', '2026-12-21'], AIRINGS);
            await expect(page.locator('[data-test="schedule-zone"]')).toHaveText(label);

            const week = Object.fromEntries([21, 22, 23, 24, 25, 26, 27].map((d) => [`2026-12-${d}`, [] as string[]]));
            expect(await shown(page)).toEqual({ ...week, ...days });
            await expect(page.locator('[data-day]', { hasText: '(Today)' })).toHaveAttribute('data-day', today);
            expect(errors).toEqual([]);
        });
    });
}

test.describe('a guest in Los Angeles while it is Monday in UTC', () => {
    test.use({ timezoneId: 'America/Los_Angeles' });

    test('still sees the week that ends today', async ({ page }) => {
        await openSchedule(page, '2026-12-28T03:00:00Z', ['2026-12-21', '2026-12-28'], AIRINGS);
        await expect(page.locator('[data-day]').last()).toHaveAttribute('data-day', '2026-12-27');
        await expect(page.locator('[data-day]').last()).toContainText('(Today)');
        await expect(page.locator('[data-day="2026-12-27"]')).toContainText('EP 4');
    });
});

test('local dates and weeks survive the change to and from summer time', () => {
    const la = localDateIn('America/Los_Angeles');
    // Clocks go forward on Mar 8 and back on Nov 1, 2026.
    expect(la('2026-03-08T07:59:00Z')).toBe('2026-03-07');
    expect(la('2026-03-09T06:59:00Z')).toBe('2026-03-08');
    expect(la('2026-03-09T07:00:00Z')).toBe('2026-03-09');
    expect(la('2026-11-02T07:59:00Z')).toBe('2026-11-01');
    expect(la('2026-11-02T08:00:00Z')).toBe('2026-11-02');
    expect(addDays('2026-03-07', 2)).toBe('2026-03-09');
    expect(mondayOf('2026-11-01')).toBe('2026-10-26');
    expect(mondayOf('2026-11-02')).toBe('2026-11-02');
    expect(zoneLabel('America/Los_Angeles', Date.parse('2026-07-01T00:00:00Z'))).toBe('Los Angeles (GMT-7)');
    expect(zoneLabel('Europe/London', Date.parse('2026-12-24T00:00:00Z'))).toBe('London (GMT)');
    expect(zoneLabel('UTC', 0)).toBe('UTC');
    expect(zoneLabel('Etc/GMT+5', 0)).toBe('GMT-5');
});

// Card 6664: accounts used to start on UTC without a word.
test.describe('an account on UTC in a browser in Los Angeles', () => {
    test.use({ timezoneId: 'America/Los_Angeles' });

    for (const { user, button, label } of [
        { user: 'zone-yes-e2e', button: 'Yes, use my time', label: /Times in Los Angeles \(GMT-[78]\)/ },
        { user: 'zone-no-e2e', button: 'Keep UTC', label: 'Times in UTC' },
    ]) {
        test(`is asked once: "${button}"`, async ({ page }) => {
            const errors = collectErrors(page);
            await page.goto('/login');
            await page.locator('#email').fill(`${user}@example.com`);
            await page.locator('#password').fill('password');
            await page.getByRole('button', { name: 'Login', exact: true }).click();
            await expect(page).not.toHaveURL(/\/login/);

            const zone = page.locator('[data-test="schedule-zone"]');
            const question = page.getByRole('region', { name: 'Time zone' });
            await page.goto('/schedule');
            await expect(question).toContainText(/Show times in Los Angeles \(GMT-[78]\)\?/);
            await expect(zone).toContainText('Times in UTC');

            await question.getByRole('button', { name: button }).click();
            await expect(question).toHaveCount(0);
            await expect(zone).toContainText(label);

            await page.reload();
            await expect(zone).toContainText(label);
            await page.waitForFunction(() => performance.getEntriesByName('anitrack:ready').length > 0);
            await expect(question).toHaveCount(0);
            expect(errors).toEqual([]);
        });
    }
});

// Chrome still calls India's zone Asia/Calcutta, which PHP doesn't list.
test.describe('signing up in India', () => {
    test.use({ timezoneId: 'Asia/Calcutta' });

    test('the account starts with the browser\'s time zone', async ({ page }) => {
        const errors = collectErrors(page);
        const name = `zone-${Date.now().toString(36)}`;
        await page.goto('/register');
        await page.locator('#name').fill('Zone New');
        await page.locator('#username').fill(name);
        await page.locator('#email').fill(`${name}@example.com`);
        await page.locator('#password').fill('correct-horse-42');
        await page.locator('#password_confirmation').fill('correct-horse-42');
        await page.getByRole('button', { name: 'Sign Up', exact: true }).click();
        await expect(page).not.toHaveURL(/\/register/);

        await page.goto('/schedule');
        await expect(page.locator('[data-test="schedule-zone"]')).toContainText('Times in Kolkata (GMT+5:30)');
        await expect(page.getByRole('region', { name: 'Time zone' })).toHaveCount(0);
        await page.goto('/settings');
        await expect(page.getByRole('combobox', { name: 'Timezone' })).toContainText('Asia/Kolkata');
        expect(errors).toEqual([]);
    });
});

const WEEK: [string, string] = ['2026-12-21', '2026-12-21'];
const EVERY_DAY: Slot[] = [21, 22, 23, 24, 25, 26, 27].map((d) => ({ episode: d, airs_at: `2026-12-${d}T12:00:00+00:00` }));

// Card 6683: on a phone, today was about three screens down.
test.describe('on a phone', () => {
    test.use({ viewport: { width: 390, height: 844 }, timezoneId: 'UTC' });

    test('the schedule opens on today, and the other days are a press away', async ({ page }) => {
        const errors = collectErrors(page);
        const long = Array.from({ length: 30 }, (_, i) => ({ episode: 100 + i, airs_at: '2026-12-24T13:00:00+00:00' }));
        await openSchedule(page, '2026-12-24T10:00:00Z', WEEK, [...EVERY_DAY, ...long]);

        const heading = page.getByRole('heading', { level: 2 });
        const days = page.getByRole('group', { name: 'Day' }).getByRole('button');
        await expect(days).toHaveCount(7);
        await expect(heading).toHaveText(/Thu, Dec 24/);
        await expect(page.getByRole('button', { name: 'Thursday, December 24 (today)' })).toHaveAttribute('aria-pressed', 'true');
        await expect(heading).toBeInViewport();

        // The buttons stay on screen, right under the header.
        await page.evaluate(() => window.scrollTo(0, 1200));
        const monday = page.getByRole('button', { name: 'Monday, December 21' });
        await expect(monday).toBeInViewport({ ratio: 1 });
        await monday.click();
        await expect(heading).toHaveText(/Mon, Dec 21/);
        await expect(heading).toBeInViewport();
        await expect(page.getByText('Show 21')).toBeVisible();
        await expect(page.getByText('Show 24')).toBeHidden();
        await expect(monday).toHaveAttribute('aria-pressed', 'true');
        expect(errors).toEqual([]);
    });

    test('next week opens on its Monday', async ({ page }) => {
        await openSchedule(page, '2026-12-16T10:00:00Z', WEEK, EVERY_DAY, '/schedule?week=1');
        await expect(page.getByRole('heading', { level: 2 })).toHaveText(/Mon, Dec 21/);
    });
});

// Card 6710: from 1024 px seven columns left a title about 26 px.
test('titles are readable on tablets and laptops', async ({ page }) => {
    const title = 'The Exiled Heavy Knight Knows How to Game the System Season 2';
    await page.setViewportSize({ width: 1024, height: 768 });
    await openSchedule(page, '2026-12-24T10:00:00Z', WEEK, EVERY_DAY.map((slot) => ({ ...slot, title, score: 8.1 })));

    for (const { width, columns, room } of [{ width: 1024, columns: 4, room: 150 }, { width: 1280, columns: 7, room: 95 }, { width: 1366, columns: 7, room: 95 }]) {
        await page.setViewportSize({ width, height: 768 });
        const lefts = await page.locator('[data-day]').evaluateAll((days) => days.map((day) => Math.round(day.getBoundingClientRect().left)));
        expect(new Set(lefts).size, `columns at ${width} px`).toBe(columns);
        for (const box of await page.locator('[data-test="schedule-title"]').evaluateAll((titles) => titles.map((el) => ({
            width: el.clientWidth,
            isCut: el.scrollHeight > el.clientHeight || el.scrollWidth > el.clientWidth,
        })))) {
            expect(box.width, `title width at ${width} px`).toBeGreaterThanOrEqual(room);
            expect(box.isCut).toBe(false);
        }
    }
});

test('the week you are looking at looks chosen', async ({ page }) => {
    await page.goto('/schedule');
    const thisWeek = page.getByRole('button', { name: 'This Week' });
    const nextWeek = page.getByRole('button', { name: 'Next Week' });
    await expect(thisWeek).toHaveAttribute('aria-pressed', 'true');
    await expect(thisWeek).toBeEnabled();
    await expect(nextWeek).toHaveAttribute('aria-pressed', 'false');

    await nextWeek.click();
    await expect(page).toHaveURL(/week=1/);
    await expect(nextWeek).toHaveAttribute('aria-pressed', 'true');
    await expect(thisWeek).toHaveAttribute('aria-pressed', 'false');
});
