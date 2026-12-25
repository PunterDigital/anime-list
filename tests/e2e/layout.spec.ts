import { expect, test, type Page } from '@playwright/test';

// Cards 6721, 6694 and 6719: small layout breaks, measured at the widths where they happened.
const box = async (page: Page, selector: string) => (await page.locator(selector).first().boundingBox())!;

const noSidewaysScroll = (page: Page) => expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);

for (const width of [320, 390]) {
    test.describe(`${width} px wide`, () => {
        test.use({ viewport: { width, height: 844 } });

        test('a voice actor page starts with a small photo and the name next to it', async ({ page }) => {
            await page.goto('/people/voice-e2e');
            const name = page.getByRole('heading', { level: 1 });
            await expect(name).toBeVisible();
            const photo = await box(page, '[data-test="person-photo"]');
            const title = (await name.boundingBox())!;
            expect(photo.width).toBeLessThanOrEqual(130);
            expect(title.x).toBeGreaterThan(photo.x + photo.width);
            expect(Math.abs(title.y - photo.y)).toBeLessThan(10);
            // The facts too, and the roles start on the first screen.
            const facts = (await page.getByText('Born').boundingBox())!;
            expect(facts.x).toBeGreaterThan(photo.x + photo.width);
            expect((await page.getByRole('heading', { name: 'Voice Acting Roles' }).boundingBox())!.y).toBeLessThan(500);
            await noSidewaysScroll(page);
        });

        test('the avatar on a profile is round, and no tile sits alone', async ({ page }) => {
            await page.goto('/user/long-e2e');
            const avatar = await box(page, '[data-ui="avatar"]');
            expect(avatar.width).toBe(80);
            expect(avatar.height).toBe(80);
            const [total, mean] = await Promise.all(['Total Entries', 'Mean Score'].map(async (t) => (await page.getByText(t).locator('..').boundingBox())!));
            // The third tile is as wide as the two above it.
            expect(mean!.width).toBeGreaterThan(total!.width * 2);
            await noSidewaysScroll(page);
        });

        test('the season switcher stays on one line', async ({ page }) => {
            await page.goto('/seasonal');
            const title = page.getByRole('heading', { level: 2 }).first();
            const row = title.locator('..');
            await expect(row).toBeVisible();
            expect((await row.boundingBox())!.height).toBeLessThanOrEqual(40);
            // The buttons still say the year to a screen reader.
            await expect(row.getByRole('link').first()).toHaveAccessibleName(/\d{4}/);
            await noSidewaysScroll(page);
        });
    });
}

test('a long name is shortened in the header', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#email').fill('long-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('main').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await page.setViewportSize({ width: 768, height: 900 });
    await expect(page.locator('nav').first().getByText('Maximiliana')).toBeVisible();
    expect((await box(page, 'nav')).height).toBeLessThanOrEqual(65);
    await noSidewaysScroll(page);
});

for (const width of [320, 390]) {
    test(`the API docs fit a ${width} px phone, and wide parts scroll in their own box`, async ({ page }) => {
        await page.setViewportSize({ width, height: 844 });
        await page.goto('/developers');
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        await noSidewaysScroll(page);

        // Every box that scrolls can be reached with the keyboard.
        const unreachable = await page.locator('main .overflow-x-auto').evaluateAll((els) => els.filter((el) => (el as HTMLElement).tabIndex !== 0).length);
        expect(unreachable).toBe(0);
        const code = page.getByRole('region', { name: 'Example' }).first();
        await code.focus();
        await expect(code).toBeFocused();

        // Copy sits above the code, not on it.
        const copy = (await page.getByRole('button', { name: 'Copy' }).first().boundingBox())!;
        expect(copy.y + copy.height).toBeLessThanOrEqual((await code.boundingBox())!.y + 1);
    });
}

test('lines of text stay short on a wide screen', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    for (const path of ['/about', '/how-it-works', '/alternatives', '/developers', '/terms', '/privacy', '/blog/welcome-to-the-anitrack-blog']) {
        await page.goto(path);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        // About 80 characters for text of more than one line: 65ch, in ems of each paragraph's own size.
        const widest = await page.locator('main p').evaluateAll((els) => Math.max(0, ...els.filter((el) => el.getBoundingClientRect().height > 32).map((el) => el.getBoundingClientRect().width / parseFloat(getComputedStyle(el).fontSize))));
        expect(widest, path).toBeLessThanOrEqual(45);
    }
});

// The seeded titles have no pictures: the page data gets some, and the test answers for AniList.
async function withCovers(page: Page, fail = false) {
    const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="230" height="325"><rect width="230" height="325" fill="#e4a15d"/></svg>';
    await page.route('https://s4.anilist.co/**', (route) => (fail ? route.abort() : route.fulfill({ contentType: 'image/svg+xml', body: svg })));
    await page.route(/127\.0\.0\.1:\d+\/($|anime)/, async (route) => {
        const response = await route.fetch();
        const body = (await response.text())
            .replace(/"(cover_image_large|cover_image_medium|banner_image)":null/g, '"$1":"https://s4.anilist.co/e2e/$1.png"');
        await route.fulfill({ response, body });
    });
}

test('a home row shows part of the next poster, and links to the whole list', async ({ page }) => {
    for (const width of [360, 390, 430]) {
        await page.setViewportSize({ width, height: 844 });
        await page.goto('/');
        const row = page.locator('section', { has: page.getByRole('heading', { name: 'Trending this week' }) }).locator('.overflow-x-auto');
        const [view, third] = [(await row.boundingBox())!, (await row.locator('> *').nth(2).boundingBox())!];
        const shown = (view.x + view.width - third.x) / third.width;
        expect(shown, `${width} px`).toBeGreaterThanOrEqual(0.2);
        expect(shown, `${width} px`).toBeLessThan(0.9);
    }
    await page.getByRole('link', { name: 'See all trending anime' }).click();
    await expect(page).toHaveURL(/\/anime\?sort=-trending$/);
});

test('poster grids grow with the window, in one shape', async ({ page }) => {
    const columns = async (path: string, width: number) => {
        await page.setViewportSize({ width, height: 900 });
        await page.goto(path);
        const grid = page.locator('main .grid', { has: page.locator('h3') }).last();
        await expect(grid).toBeVisible();
        return grid.evaluate((el) => getComputedStyle(el).gridTemplateColumns.split(' ').length);
    };
    expect(await columns('/anime', 1024)).toBe(4);
    expect(await columns('/anime', 1280)).toBe(6);
    expect(await columns('/anime', 1536)).toBe(7);
    expect(await columns('/studios/kumo-studio', 1536)).toBe(8);
    expect(await columns('/people', 1536)).toBe(8);
    for (const [path, poster] of [['/anime', 'main h3'], ['/', 'main h3'], ['/studios/kumo-studio', 'main h3']] as const) {
        await page.goto(path);
        const box = page.locator('main a:has(h3)').first().locator('[class*="aspect-"]');
        await expect(page.locator(poster).first()).toBeVisible();
        const { width, height } = (await box.boundingBox())!;
        expect(width / height, path).toBeCloseTo(5 / 7, 2);
    }
});

test('a cover that does not load leaves its box with the title', async ({ page }) => {
    await withCovers(page, true);
    await page.goto('/anime');
    const first = page.locator('main a:has(h3)').first();
    await expect(first.locator('[data-test="cover-failed"]')).toBeVisible();
    await expect(first.locator('[data-test="cover-failed"]')).toHaveText((await first.locator('h3').textContent())!.trim());
    // The browser's broken-image icon is nowhere.
    await expect(first.locator('img')).toHaveCount(0);

    // The anime page's banner too: the colour behind it stays.
    await page.goto('/anime/kumo-e2e-show');
    await expect(page.locator('[data-test="cover-failed"]').first()).toBeVisible();
    await expect(page.locator('[data-test="anime-banner"]')).toHaveCount(0);
});

test('the banner fades out where the page is wider than its column', async ({ page }) => {
    await withCovers(page);
    await page.goto('/anime/kumo-e2e-show');
    const fade = page.locator('[data-test="banner-fade"]');
    await page.setViewportSize({ width: 1920, height: 900 });
    await expect(fade).toBeVisible();
    await page.setViewportSize({ width: 1024, height: 900 });
    await expect(fade).toBeHidden();
});
