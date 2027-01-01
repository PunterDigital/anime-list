import { expect, test, type Locator, type Page } from '@playwright/test';

// My List and the public list share their tabs, filters and views (cards 6674, 6676, 6711, 6712).
// Seeded: shelf-e2e's public list, 125 titles; 001-005 are "Watching", the rest "Completed", and
// 001-036 have one of 18 genres. Nothing here changes an entry, except +1 on list-actions' list.

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

async function signIn(page: Page, user = 'shelf-e2e') {
    await page.goto('/login');
    await page.locator('#email').fill(`${user}@example.com`);
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

const PUBLIC = '/user/shelf-e2e/list';
const entries = (page: Page) => page.locator('[data-test="list-entry"]');
const titles = (page: Page) => page.locator('[data-test="entry-title"]');
const amount = (page: Page) => page.locator('[data-test="list-amount"]');
const view = (page: Page, name: string) => page.getByRole('group', { name: 'View' }).getByRole('button', { name });
const box = async (locator: Locator) => (await locator.boundingBox())!;

function overlap(a: { x: number, y: number, width: number, height: number }, b: typeof a) {
    return a.x < b.x + b.width - 1 && b.x < a.x + a.width - 1 && a.y < b.y + b.height - 1 && b.y < a.y + a.height - 1;
}

for (const width of [320, 390]) {
    test(`at ${width} px every view has readable titles`, async ({ page }) => {
        await page.setViewportSize({ width, height: 844 });
        const errors = collectErrors(page);
        await signIn(page);
        for (const path of ['/list', PUBLIC]) {
            await page.goto(path);
            for (const name of ['Grid', 'Rows', 'Table']) {
                await view(page, name).click();
                await expect(view(page, name)).toHaveAttribute('aria-pressed', 'true');
                const entry = entries(page).nth(1);
                await expect(entry).toBeVisible();
                const title = await box(entry.locator('[data-test="entry-title"]'));
                expect(title.width, `${name} on ${path}`).toBeGreaterThan(name === 'Rows' ? 180 : 100);
                expect(title.height).toBeGreaterThan(12);
                if (name !== 'Grid') {
                    const progress = entry.locator('[data-test="entry-progress"]');
                    await expect(progress).toBeVisible();
                    expect(overlap(title, await box(progress))).toBe(false);
                }
                if (name === 'Table') {
                    const score = await box(entry.locator('[data-test="entry-score"]'));
                    expect(overlap(title, score)).toBe(false);
                    expect(overlap(score, await box(entry.locator('[data-test="entry-progress"]')))).toBe(false);
                }
                // +1 and Edit are big enough for a thumb (card 6686).
                for (const button of await entry.getByRole('button').all()) {
                    const size = await box(button);
                    expect(Math.min(size.width, size.height), `${name} buttons`).toBeGreaterThanOrEqual(40);
                }
                expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
            }
        }
        expect(errors).toEqual([]);
    });
}

test('Rows on a phone shows the episode that +1 counts', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'tracker-e2e');
    await page.goto('/list?view=compact');
    const entry = entries(page).filter({ hasText: 'Track E2E Third' });
    const progress = entry.locator('[data-test="entry-progress"]');
    const before = Number((await progress.innerText()).split('/')[0]);
    await expect(progress).toHaveText(`${before} / 12`);
    const saved = page.waitForResponse((r) => r.request().method() === 'PATCH');
    await entry.getByRole('button', { name: /^\+1/ }).click();
    await expect(progress).toHaveText(`${before + 1} / 12`);
    await saved;
});

test('the public list is My List without the buttons, and each remembers its own view', async ({ page }) => {
    const errors = collectErrors(page);
    await signIn(page);
    await page.goto('/list');
    await view(page, 'Table').click();
    await expect(page).toHaveURL(/view=table/);

    await page.goto(PUBLIC);
    await expect(view(page, 'Grid')).toHaveAttribute('aria-pressed', 'true');
    await expect(view(page, 'Grid')).toHaveText('Grid');
    expect((await view(page, 'Grid').locator('span').boundingBox())!.width).toBeGreaterThan(20);
    await expect(entries(page).first()).toContainText('Shelf E2E 125');
    for (const name of ['Grid', 'Rows', 'Table']) {
        await view(page, name).click();
        await expect(entries(page).first()).toBeVisible();
        await expect(entries(page).getByRole('button')).toHaveCount(0);
    }
    await view(page, 'Rows').click();

    await page.goto('/list');
    await expect(view(page, 'Table')).toHaveAttribute('aria-pressed', 'true');
    await page.goto(PUBLIC);
    await expect(view(page, 'Rows')).toHaveAttribute('aria-pressed', 'true');
    expect(errors).toEqual([]);
});

test('Table has low rows, headings that stay, and scores that line up', async ({ page }) => {
    await page.goto(`${PUBLIC}?view=table`);
    const row = await box(entries(page).nth(3));
    expect(row.height).toBeGreaterThanOrEqual(36);
    expect(row.height).toBeLessThanOrEqual(44);
    await expect(entries(page).first().locator('[data-test="entry-score"]')).toHaveCSS('text-align', 'right');

    await entries(page).nth(80).scrollIntoViewIfNeeded();
    const heading = page.getByRole('columnheader', { name: 'Title' });
    await expect(heading).toBeInViewport();
    expect((await box(heading)).y).toBeGreaterThanOrEqual(await page.locator('nav').first().evaluate((nav) => nav.getBoundingClientRect().bottom) - 2);
});

test('filters, sort, "Show more" and the place survive Back and a reload', async ({ page }) => {
    const errors = collectErrors(page);
    await signIn(page);
    await page.goto('/list');
    await expect(amount(page)).toHaveText('125 titles');

    // Every genre can be picked, also the last ones in the alphabet.
    await page.getByRole('button', { name: /^Completed/ }).click();
    await page.getByRole('combobox', { name: 'Sort' }).selectOption('title');
    await page.getByRole('button', { name: 'Thriller' }).click();
    await page.getByLabel('Search this list').fill('shelf e2e 0');
    await expect(titles(page)).toHaveText(['018', '036'].map((n) => `Shelf E2E ${n}`));
    await expect(amount(page)).toHaveText('2 of 125 titles');
    await expect(amount(page)).toHaveAttribute('role', 'status');

    // Pressed at once: the search is saved before the page is left.
    await page.getByLabel('Search this list').fill('shelf e2e 03');
    await expect(titles(page)).toHaveText(['Shelf E2E 036']);
    await titles(page).first().click();
    await expect(page).toHaveURL(/\/anime\/shelf-e2e-036/);
    await page.goBack();
    const kept = async () => {
        await expect(titles(page)).toHaveText(['Shelf E2E 036']);
        await expect(page.getByLabel('Search this list')).toHaveValue('shelf e2e 03');
        await expect(page.getByRole('combobox', { name: 'Sort' })).toHaveValue('title');
        await expect(page.getByRole('button', { name: 'Thriller' })).toHaveAttribute('aria-pressed', 'true');
        await expect(page.getByRole('button', { name: /^Completed/ })).toHaveAttribute('aria-pressed', 'true');
    };
    await kept();
    await page.reload();
    await kept();
    // The server writes the address the same way: another spelling would lose the place on a reload.
    await page.getByRole('button', { name: 'Slice of Life' }).click();
    await page.getByLabel('Search this list').fill("it's (a) test! 100% é");
    await page.waitForTimeout(400);
    await page.reload();
    // The page the server sent: what the browser keeps in its history is encrypted (card 7140).
    expect(await page.evaluate(() => JSON.parse(document.querySelector('script[data-page]')!.textContent!).url)).toBe(await page.evaluate(() => location.pathname + location.search));
    expect(await page.evaluate(() => (performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming).name)).toBe(page.url());

    // Nothing left: the way out is there.
    await page.getByLabel('Search this list').fill('nothing like this');
    await expect(page.getByText('No titles match')).toBeVisible();
    await expect(amount(page)).toHaveText('0 of 125 titles');
    await page.getByRole('button', { name: 'Clear filters' }).click();
    await expect(amount(page)).toHaveText('125 titles');

    // The place, past "Show more". Inertia writes it down a moment after the scrolling stops.
    const settled = async () => {
        await expect.poll(() => page.evaluate(() => window.scrollY > 0 && window.scrollY === window.history.state?.documentScrollPosition?.top)).toBe(true);
        return page.evaluate(() => window.scrollY);
    };
    await page.getByRole('button', { name: 'Show more (5 left)' }).click();
    const last = titles(page).filter({ hasText: 'Shelf E2E 124' });
    await last.scrollIntoViewIfNeeded();
    const place = await settled();
    expect(place).toBeGreaterThan(1000);
    await last.click();
    await expect(page).toHaveURL(/\/anime\/shelf-e2e-124/);
    await page.goBack();
    await expect(last).toBeInViewport();
    expect(Math.abs(await page.evaluate(() => window.scrollY) - place)).toBeLessThan(20);
    await settled();
    await page.reload();
    await expect(last).toBeInViewport();
    expect(errors).toEqual([]);
});

test('the first title starts high on the screen, and the chosen tab is in view', async ({ page }) => {
    await signIn(page);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto('/list');
    expect((await box(entries(page).first())).y).toBeLessThan(768 / 2);
    // Beside the title, not under it.
    const heading = await box(page.getByRole('heading', { level: 1 }));
    expect((await box(page.getByRole('link', { name: 'Import' }))).y).toBeLessThan(heading.y + heading.height);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/list?status=completed');
    expect((await box(entries(page).first())).y).toBeLessThan(844 * 0.6);
    await expect(page.locator('[data-test="list-stats"]')).toHaveText(/Watching\s*5\s*Completed\s*120\s*Avg score.*Time/);
    expect((await box(page.locator('[data-test="list-stats"]'))).height).toBeLessThan(30);
    await expect(page.getByRole('button', { name: /^Completed/ })).toBeInViewport({ ratio: 0.95 });
    const genres = await box(page.getByRole('group', { name: 'Genres' }));
    expect(genres.height).toBeLessThan(45);
    await page.goto('/list?status=dropped');
    await expect(page.getByRole('button', { name: /^Dropped/ })).toBeInViewport({ ratio: 0.95 });
});
