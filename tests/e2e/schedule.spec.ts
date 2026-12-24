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
    [...day.querySelectorAll('a')].map((a) => a.textContent!.match(/EP (\d+) · (\d\d:\d\d [AP]M)/)!.slice(1).join(' ')),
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
    expect(zoneLabel('UTC', 0)).toBe('UTC');
    expect(zoneLabel('Etc/GMT+5', 0)).toBe('GMT-5');
});
