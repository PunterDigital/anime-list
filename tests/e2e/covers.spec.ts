import { devices, expect, test, type Page } from '@playwright/test';

// Card 6407: covers download only when they're nearly on screen, and the anime page's
// banner waits on phones. Seeded titles have no pictures, so the page data gets some here
// and AniList's CDN is answered by the test.
const COVER = 'https://s4.anilist.co/e2e/cover.png';
const BANNER = 'https://s4.anilist.co/e2e/banner.png';
const PIXEL = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
    'base64',
);

/** Gives every anime in the page data a cover (numbered, in order) and a banner. */
async function withPictures(page: Page) {
    const requested: string[] = [];
    await page.route('https://s4.anilist.co/**', (route) => {
        requested.push(route.request().url());
        return route.fulfill({ contentType: 'image/png', body: PIXEL });
    });
    await page.route(/127\.0\.0\.1:\d+\/(anime|top)/, async (route) => {
        const response = await route.fetch();
        let n = 0;
        const body = (await response.text())
            .replace(/"cover_image_(large|medium)":null/g, (_, size) => `"cover_image_${size}":"${COVER}?${size}-${Math.floor(n++ / 2)}"`)
            .replace(/"cover_image_color":(null|"[^"]*")/g, '"cover_image_color":"#e4a15d"')
            .replace(/"banner_image":null/g, `"banner_image":"${BANNER}"`);
        await route.fulfill({ response, body });
    });
    return requested;
}

const phone = { viewport: devices['Pixel 7'].viewport };

test.describe('on a phone', () => {
    test.use(phone);

    test('a long list downloads the covers on screen, and the rest when scrolled to', async ({ page }) => {
        const requested = await withPictures(page);
        await page.goto('/top');
        const rows = await page.locator('main h3').count();
        expect(rows).toBeGreaterThan(20);

        await expect.poll(() => requested.length).toBeGreaterThan(2);
        await page.waitForLoadState('networkidle');
        // 839 px of screen at about 100 px a row.
        expect(requested.length).toBeLessThan(12);
        expect(requested.every((url) => url.includes('medium'))).toBe(true);

        // Until its cover comes, a row shows the anime's colour in a box of the same size.
        const last = page.locator('main a:has(h3)').last();
        await expect(last.locator('img')).toHaveCount(0);
        const before = await last.boundingBox();
        await expect(last.locator('[style*="background-color"]')).toHaveCSS('background-color', 'rgb(228, 161, 93)');

        await last.scrollIntoViewIfNeeded();
        await expect(last.locator('img')).toBeVisible();
        expect((await last.boundingBox())!.height).toBe(before!.height);
    });

    test('the banner waits until the page can be used, after the cover', async ({ page }) => {
        const requested = await withPictures(page);
        let release = () => {};
        const held = new Promise<void>((resolve) => { release = resolve; });
        await page.route('https://s4.anilist.co/e2e/cover.png*', async (route) => {
            requested.push(route.request().url());
            await held;
            await route.fulfill({ contentType: 'image/png', body: PIXEL });
        });

        await page.goto('/anime/kumo-e2e-show', { waitUntil: 'commit' });
        await page.waitForFunction(() => performance.getEntriesByName('anitrack:ready').length > 0);
        await expect.poll(() => requested.length).toBeGreaterThan(0);
        await page.waitForTimeout(500);
        expect(requested).not.toContain(BANNER);

        release();
        await expect.poll(() => requested).toContain(BANNER);
        await expect(page.locator('[data-test="anime-banner"]')).toHaveCSS('opacity', '1');
    });
});

test('a wide screen shows the banner without waiting', async ({ page }) => {
    const requested = await withPictures(page);
    await page.goto('/anime/kumo-e2e-show');
    await expect.poll(() => requested).toContain(BANNER);
    await expect(page.locator('[data-test="anime-banner"]')).toHaveCSS('opacity', '1');
});
