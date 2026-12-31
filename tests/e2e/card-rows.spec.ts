import { expect, test, type Page } from '@playwright/test';

// Card 8017: the sideways rows have arrows instead of a scroll bar. The mood row is used here,
// because the spec decides how many cards it has.
const card = (n: number) => ({
    id: 9000 + n, anilist_id: 9000 + n, slug: `row-card-${n}`, title_romaji: `Row Card ${n}`,
    title_english: null, format: 'TV', episodes: 12, cover_image_large: null, cover_image_medium: null,
    cover_image_color: null, average_score: 7, genres: [], next_airing_episode: null,
});

async function openRow(page: Page, cards: number) {
    await page.route('**/api/discover/mood/**', (route) => route.fulfill({
        json: { slug: 'x', length: null, data: Array.from({ length: cards }, (_, n) => card(n)) },
    }));
    await page.goto('/');
    await page.getByRole('button', { pressed: false }).filter({ has: page.locator('.text-2xl') }).first().click();
    const section = page.locator('section', { has: page.getByRole('heading', { name: "I'm in the mood for…" }) });
    await expect(section.getByRole('link', { name: 'Row Card 0' })).toBeVisible();
    return {
        row: section.locator('.overflow-x-auto'),
        previous: section.getByRole('button', { name: /^Previous: / }),
        next: section.getByRole('button', { name: /^Next: / }),
    };
}

const left = (row: ReturnType<Page['locator']>) => row.evaluate((el) => el.scrollLeft);

for (const viewport of [{ width: 390, height: 844 }, { width: 1366, height: 768 }]) {
    test.describe(`${viewport.width} px wide`, () => {
        test.use({ viewport, contextOptions: { reducedMotion: 'reduce' } });

        test('the arrows go through the whole row and are off at its ends', async ({ page }) => {
            const { row, previous, next } = await openRow(page, 24);

            // No scroll bar: it would take room between the row's inside and outside height.
            expect(await row.evaluate((el) => getComputedStyle(el).scrollbarWidth)).toBe('none');
            await expect(previous).toHaveAttribute('aria-disabled', 'true');
            await expect(next).not.toHaveAttribute('aria-disabled');
            await expect(row).toHaveCSS('mask-image', /gradient/);

            const width = await row.evaluate((el) => el.clientWidth);
            await next.click();
            // At once, without an animation, and a bit less than a screen.
            const moved = await left(row);
            expect(moved).toBeGreaterThan(width * 0.7);
            expect(moved).toBeLessThan(width);
            await expect(previous).not.toHaveAttribute('aria-disabled');

            for (let i = 0; i < 30 && !(await next.getAttribute('aria-disabled')); i++) {
                const before = await left(row);
                await next.click();
                await expect.poll(() => left(row)).toBeGreaterThan(before);
                await page.evaluate(() => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done))));
            }
            await expect(next).toHaveAttribute('aria-disabled', 'true');
            await expect(row.getByRole('link', { name: 'Row Card 23' })).toBeInViewport({ ratio: 0.9 });

            await previous.click();
            await expect(next).not.toHaveAttribute('aria-disabled');
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(viewport.width);
        });

        test('a card that gets the keyboard focus comes on screen', async ({ page }) => {
            const { row } = await openRow(page, 24);
            await row.getByRole('link', { name: 'Row Card 0' }).focus();
            for (let i = 0; i < 9; i++) await page.keyboard.press('Tab');

            const focused = row.getByRole('link', { name: 'Row Card 9' });
            await expect(focused).toBeFocused();
            await expect(async () => {
                const [view, box] = [(await row.boundingBox())!, (await focused.boundingBox())!];
                expect(box.x).toBeGreaterThanOrEqual(view.x);
                expect(box.x + box.width).toBeLessThanOrEqual(view.x + view.width);
            }).toPass({ timeout: 5000 });
        });

        test('a row that fits has no arrows and no fade', async ({ page }) => {
            const { row, previous, next } = await openRow(page, 2);
            await expect(previous).toHaveCount(0);
            await expect(next).toHaveCount(0);
            await expect(row).toHaveCSS('mask-image', 'none');
        });
    });
}

test.describe('on a touch screen', () => {
    test.use({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });

    test('there are no arrows, and the row still scrolls', async ({ page }) => {
        const { row, next } = await openRow(page, 24);
        await expect(next).toBeHidden();
        await row.evaluate((el) => el.scrollBy({ left: 200 }));
        expect(await left(row)).toBeGreaterThan(100);
    });
});
