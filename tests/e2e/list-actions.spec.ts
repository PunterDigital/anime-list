import { expect, test, type Page, type Request, type Route } from '@playwright/test';

// Changing list entries on My List and the anime page: +1 (card 6666), failed saves (6667),
// busy buttons (6714) and the anime page after adding (6672). Seeded: tracker-e2e's list.

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

async function signIn(page: Page) {
    await page.goto('/login');
    await page.locator('#email').fill('tracker-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

/** Slows down every change to a list entry and counts them. */
async function slowSaves(page: Page, ms: number, url = '**/api/list/**') {
    const sent: string[] = [];
    await page.route(url, async (route: Route) => {
        sent.push(route.request().method());
        await new Promise((resolve) => setTimeout(resolve, ms));
        await route.continue();
    });
    return { sent, stop: () => page.unroute(url) };
}

/** Every change sent so far has been answered. (`networkidle` returns at once after the first load.) */
function trackSaves(page: Page) {
    let open = 0;
    const change = (request: Request) => request.method() !== 'GET' && request.url().includes('/api/');
    page.on('request', (request) => { if (change(request)) open++; });
    page.on('requestfinished', (request) => { if (change(request)) open--; });
    page.on('requestfailed', (request) => { if (change(request)) open--; });
    return async () => {
        await expect.poll(async () => {
            const before = open;
            await page.waitForTimeout(100);
            return before + open;
        }).toBe(0);
    };
}

const card = (page: Page, title: string) => page.locator('.group').filter({ hasText: title });
const plusOne = (page: Page, title: string) => card(page, title).getByRole('button', { name: /EP \d+/ });
const titles = (page: Page) => page.locator('.group p');

test('+1 stays on the title you press, and every press counts', async ({ page }) => {
    const errors = collectErrors(page);
    const saved = trackSaves(page);
    await signIn(page);
    await page.goto('/list');
    const order = ['Track E2E Third', 'Track E2E Second', 'Track E2E First'];
    await expect(titles(page)).toHaveText(order);

    const slow = await slowSaves(page, 400);
    const button = plusOne(page, 'Track E2E First');
    await button.scrollIntoViewIfNeeded();
    const box = (await button.boundingBox())!;
    for (let i = 0; i < 5; i++) {
        await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
        // The number is there at once, long before the answer.
        await expect(card(page, 'Track E2E First')).toContainText(`${3 + i}/12`, { timeout: 300 });
    }
    await expect(button).toBeFocused();
    await saved();
    await slow.stop();
    await expect(titles(page)).toHaveText(order);

    // With the keyboard, one at a time: the focus is still on the button.
    await page.keyboard.press('Enter');
    await expect(card(page, 'Track E2E First')).toContainText('8/12');
    await expect(button).toBeFocused();
    await saved();

    // Saved, and only on this title. The order changes on the next visit.
    await page.reload();
    await expect(titles(page)).toHaveText(['Track E2E First', 'Track E2E Third', 'Track E2E Second']);
    await expect(card(page, 'Track E2E First')).toContainText('8/12');
    await expect(card(page, 'Track E2E Second')).toContainText('2/12');
    await expect(card(page, 'Track E2E Third')).toContainText('2/12');

    // The anime page counts the same way, and the Back button shows what happened there.
    await card(page, 'Track E2E Second').getByRole('link').click();
    const more = page.getByRole('button', { name: '+1 episode' });
    await expect(more).toBeVisible();
    const slowHere = await slowSaves(page, 400);
    for (let i = 0; i < 4; i++) await more.click();
    await expect(page.getByText('6 / 12')).toBeVisible({ timeout: 300 });
    await expect(more).toBeFocused();
    await saved();
    await slowHere.stop();
    await page.goBack();
    await expect(card(page, 'Track E2E Second')).toContainText('6/12');
    await page.reload();
    await expect(card(page, 'Track E2E Second')).toContainText('6/12');

    expect(errors).toEqual([]);
});

test('a failed change says so and shows the real value', async ({ page, context }) => {
    const errors = collectErrors(page);
    await signIn(page);
    const failed = page.getByRole('alert').filter({ hasText: "Couldn't save. Try again." });
    const third = card(page, 'Track E2E Third');

    await page.goto('/list');
    await page.route('**/api/list/**', (route) => route.fulfill({ status: 500, body: '{}' }));
    await plusOne(page, 'Track E2E Third').click();
    await expect(failed).toBeVisible();
    await expect(third).toContainText('2/12');

    // The dialog keeps what was typed, and Escape still closes it.
    await third.getByTitle('Edit entry').click();
    const dialog = page.getByRole('dialog', { name: 'Edit Entry' });
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Failed to save' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await page.unroute('**/api/list/**');

    // Offline: the anime page's +1 and status, then a page that can't load.
    await third.getByRole('link').click();
    await expect(page.getByRole('button', { name: '+1 episode' })).toBeVisible();
    await expect(failed).toHaveCount(0, { timeout: 10_000 });
    await context.setOffline(true);
    await page.getByRole('button', { name: '+1 episode' }).click();
    await expect(failed).toBeVisible();
    await expect(page.getByText('2 / 12')).toBeVisible();
    await failed.getByRole('button', { name: 'Close' }).click();
    await expect(failed).toHaveCount(0);
    await page.getByRole('button', { name: 'Watching', exact: true }).click();
    await page.getByRole('button', { name: 'Dropped', exact: true }).click();
    await expect(failed).toBeVisible();
    await expect(page.getByRole('button', { name: 'Watching', exact: true })).toBeVisible();
    await page.getByRole('link', { name: 'Schedule' }).first().click();
    await expect(page.getByRole('alert').filter({ hasText: "Couldn't load the page" })).toBeVisible();
    await context.setOffline(false);

    // A save from My List's dialog says that it worked.
    await page.goto('/list');
    await third.getByTitle('Edit entry').click();
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'List Updated' })).toContainText('Track E2E Third');

    expect(errors.filter((e) => !/500|ERR_INTERNET_DISCONNECTED/.test(e))).toEqual([]);
});

test('buttons show they are working, and a second press sends nothing', async ({ page }) => {
    const errors = collectErrors(page);
    const saved = trackSaves(page);
    await signIn(page);

    // Adding: the page follows without a reload.
    await page.goto('/anime/track-e2e-new');
    await expect(page.getByText('Not in your list')).toBeVisible();
    const slow = await slowSaves(page, 2000, /\/api\/list/);
    await page.getByRole('button', { name: 'Add to List' }).click();
    const add = page.getByRole('dialog', { name: 'Add to List' });
    const save = add.getByRole('button', { name: 'Save' });
    // Not boundingBox(): the dialog is still growing when it opens.
    const width = await save.evaluate((el) => (el as HTMLElement).offsetWidth);
    await save.click();
    await expect(save).toHaveAttribute('aria-busy', 'true', { timeout: 300 });
    expect(await save.evaluate((el) => (el as HTMLElement).offsetWidth)).toBe(width);
    await save.click({ force: true });
    await expect(page.getByText('0 / 12')).toBeVisible();
    await expect(page.getByText('Not in your list')).toHaveCount(0);
    expect(slow.sent).toEqual(['POST']);

    // A new status shows at once.
    await page.getByRole('button', { name: 'Plan to Watch', exact: true }).click();
    await page.getByRole('button', { name: 'On Hold', exact: true }).click();
    await expect(page.getByRole('button', { name: 'On Hold', exact: true })).toBeVisible({ timeout: 300 });
    await saved();

    // Remove twice removes once.
    slow.sent.length = 0;
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    const edit = page.getByRole('dialog', { name: 'Edit Entry' });
    const remove = edit.getByRole('button', { name: 'Remove' });
    await remove.click();
    await expect(remove).toHaveAttribute('aria-busy', 'true', { timeout: 300 });
    await remove.click({ force: true });
    await expect(page.getByText('Not in your list')).toBeVisible();
    await expect(page.getByRole('alert').filter({ hasText: 'Failed' })).toHaveCount(0);
    expect(slow.sent).toEqual(['DELETE']);
    await slow.stop();

    // The playlist editor.
    await page.goto('/playlists/create');
    await page.getByPlaceholder('e.g. Gundam Watch Order').fill('Track E2E playlist');
    await page.getByRole('button', { name: 'Create Playlist' }).click();
    await expect(page).toHaveURL(/\/edit$/);
    const items = await slowSaves(page, 2000, /\/api\/playlists\/\d+\/items/);
    await page.getByPlaceholder('Search for anime to add...').fill('Kumo E2E');
    const result = page.getByRole('button', { name: /Kumo E2E Show/ });
    await result.click();
    await expect(page.getByText('Adding…')).toBeVisible({ timeout: 300 });
    await result.click();
    const removeItem = page.getByRole('button', { name: 'Remove Kumo E2E Show' });
    await expect(removeItem).toHaveCount(1);
    expect(items.sent).toEqual(['POST']);
    items.sent.length = 0;
    await removeItem.click();
    await expect(page.locator('[aria-busy="true"]')).toHaveCount(1, { timeout: 300 });
    await removeItem.click();
    await expect(removeItem).toHaveCount(0);
    expect(items.sent).toEqual(['DELETE']);

    expect(errors).toEqual([]);
});
