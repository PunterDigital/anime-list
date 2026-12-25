import { expect, test, type Page } from '@playwright/test';

// The playlist editor (card 6675): the address after a rename, what saves and what doesn't,
// failed saves, order buttons and Undo. Seeded: playlist-e2e's "Watch order E2E", three anime.

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

async function openEditor(page: Page) {
    await page.goto('/login');
    await page.locator('#email').fill('playlist-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await page.goto('/playlists/watch-order-e2e/edit');
}

const order = (page: Page) => page.locator('[data-test="item-title"]');
const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true });
const saved = (page: Page) => page.getByRole('status').filter({ hasText: /^\s*Saved\s*$/ });
// The newest one: the message it replaces is still fading out.
const failed = (page: Page) => page.getByRole('alert').filter({ hasText: "Couldn't save" }).last();

const [first, second, third] = ['Track E2E First', 'Track E2E Second', 'Track E2E Third'] as const;

test('a renamed playlist keeps its address, and the page says what is saved', async ({ page }) => {
    const errors = collectErrors(page);
    await openEditor(page);

    await expect(page.getByText('Changes here save by themselves.')).toBeVisible();
    await page.getByLabel('Title').fill('Renamed E2E');
    await expect(page.getByText('Not saved yet')).toBeVisible();
    await button(page, 'Save Changes').click();
    await expect(saved(page)).toBeVisible();
    await expect(page.getByText('Not saved yet')).toHaveCount(0);

    await page.getByRole('switch', { name: 'Public' }).uncheck();
    await expect(page.getByText('Only you can see it.')).toBeVisible();
    await expect(page.getByText('Not saved yet')).toBeVisible();
    await page.getByRole('switch', { name: 'Public' }).check();
    await expect(page.getByText('Not saved yet')).toHaveCount(0);

    await page.getByRole('link', { name: 'View', exact: true }).click();
    await expect(page).toHaveURL(/\/playlist\/watch-order-e2e$/);
    await expect(page.getByRole('heading', { name: 'Renamed E2E' })).toBeVisible();

    // The question names the playlist and what goes with it.
    await page.goto('/playlists/watch-order-e2e/edit');
    let question = '';
    page.once('dialog', (dialog) => { question = dialog.message(); void dialog.dismiss(); });
    await button(page, 'Delete').click();
    expect(question).toContain('Delete "Renamed E2E"?');
    expect(question).toContain('3 anime');
    await expect(page).toHaveURL(/\/edit$/);
    expect(errors).toEqual([]);
});

test('order, remove and Undo on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const errors = collectErrors(page);
    await openEditor(page);
    await expect(order(page)).toHaveText([first, second, third]);

    for (const name of [`Move ${second} up`, `Move ${second} down`, `Remove ${second}`]) {
        const box = (await button(page, name).boundingBox())!;
        expect(box.width).toBeGreaterThanOrEqual(40);
        expect(box.height).toBeGreaterThanOrEqual(40);
    }
    expect((await order(page).first().boundingBox())!.width).toBeGreaterThan(150);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);

    // Twice in a row, with the keyboard: the focus follows the item.
    await button(page, `Move ${third} up`).focus();
    await page.keyboard.press('Enter');
    await expect(order(page)).toHaveText([first, third, second]);
    await expect(button(page, `Move ${third} up`)).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(order(page)).toHaveText([third, first, second]);
    await expect(button(page, `Move ${third} down`)).toBeFocused();
    await expect(saved(page)).toBeVisible();

    await page.getByLabel(`Note for ${first}`).fill('Skip the recap');
    await page.getByLabel(`Note for ${first}`).blur();
    await expect(saved(page)).toBeVisible();
    await button(page, `Remove ${first}`).click();
    await expect(page.getByText(`Removed ${first}`)).toBeVisible();
    const undo = button(page, `Undo: put ${first} back`);
    await expect(undo).toBeFocused();
    await undo.click();
    await expect(order(page)).toHaveText([third, first, second]);
    await expect(saved(page)).toBeVisible();

    await page.reload();
    await expect(order(page)).toHaveText([third, first, second]);
    await expect(page.getByLabel(`Note for ${first}`)).toHaveValue('Skip the recap');
    expect(errors).toEqual([]);
});

test('a failed save says so, and a failed order goes back', async ({ page }) => {
    const errors = collectErrors(page);
    await openEditor(page);
    await expect(order(page)).toHaveCount(3);
    const before = await order(page).allTextContents();
    await page.route('**/api/playlists/**', (route) => route.fulfill({ status: 500, body: '{}' }));

    await page.getByLabel('Title').fill('Never saved E2E');
    await button(page, 'Save Changes').click();
    await expect(failed(page)).toContainText('Your changes are still here.');
    await expect(page.getByText('Not saved yet')).toBeVisible();

    await button(page, `Move ${second} up`).click();
    await expect(failed(page)).toContainText('The order is back to how it was.');
    await expect(order(page)).toHaveText(before);

    await button(page, `Remove ${second}`).click();
    await expect(failed(page)).toContainText(`${second} wasn't removed.`);
    await expect(order(page)).toHaveText(before);

    const optional = page.getByRole('checkbox', { name: `${second} is optional` });
    await optional.click();
    await expect(failed(page)).toContainText(`The change to ${second} wasn't saved.`);
    await expect(optional).not.toBeChecked();

    await page.getByPlaceholder('Search for anime to add...').fill('Kumo E2E');
    await page.getByRole('button', { name: /Kumo E2E Show/ }).click();
    await expect(failed(page)).toContainText("Kumo E2E Show wasn't added.");
    await expect(saved(page)).toHaveCount(0);
    expect(errors.filter((e) => !/500/.test(e))).toEqual([]);
});
