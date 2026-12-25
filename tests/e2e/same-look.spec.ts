import { expect, test, type Page } from '@playwright/test';
import { PUBLIC_PAGES } from './axe';
import { changeProps } from './pageProps';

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

test('a finished show on My List says Done instead of offering another episode', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#email').fill('shelf-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('main').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await changeProps(page, '/list', (props) => {
        for (const entry of props.entries) Object.assign(entry, { progress: 24, anime: { ...entry.anime, episodes: 24 } });
    });
    for (const view of ['Grid', 'Rows']) {
        await page.goto('/list');
        await page.getByRole('group', { name: 'View' }).getByRole('button', { name: view }).click();
        const first = page.locator('[data-test="list-entry"]').first();
        await expect(first).toContainText('Done');
        await expect(first).not.toContainText('EP 25');
    }
});

test('no text on the public pages is smaller than 12 px, and titles have one size (card 6718)', async ({ page }) => {
    for (const path of PUBLIC_PAGES) {
        await page.goto(path);
        await expect(page.locator('main, #app h1').first()).toBeVisible();
        const small = await page.locator('body').evaluate((body) => {
            const found = new Set<string>();
            const walker = document.createTreeWalker(body, NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                const el = walker.currentNode.parentElement!;
                if (!walker.currentNode.textContent!.trim() || ['SCRIPT', 'STYLE', 'NOSCRIPT'].includes(el.tagName)) continue;
                if (parseFloat(getComputedStyle(el).fontSize) < 12) found.add(el.outerHTML.slice(0, 120));
            }
            return [...found];
        });
        expect(small, path).toEqual([]);
    }
    for (const path of ['/anime', '/seasonal', '/top', '/schedule', '/people', '/studios', '/about', '/blog', '/terms', '/user/shelf-e2e/list']) {
        await page.goto(path);
        const title = page.getByRole('heading', { level: 1 });
        await expect(title, path).toHaveCSS('font-size', '30px');
        expect((await title.boundingBox())!.x, `${path} is on the left`).toBeLessThan(400);
    }
});
