import { expect, test, type Page } from '@playwright/test';
import { hits, PUBLIC_PAGES } from './axe';

// Card 6685: every field has a name, every toggle says whether it's on, and focus is never
// hidden under the header.
const RULES = [
    'label', 'select-name', 'button-name', 'link-name', 'aria-input-field-name', 'aria-toggle-field-name',
    'nested-interactive', 'page-has-heading-one', 'scrollable-region-focusable', 'aria-valid-attr-value',
];

async function signIn(page: Page, email = 'shelf-e2e@example.com') {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill('password');
    await page.locator('main').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

async function check(page: Page, paths: string[]) {
    const found: Record<string, string[]> = {};
    for (const path of paths) {
        const response = await page.goto(path);
        expect(response?.status(), path).toBe(path === '/nope' ? 404 : 200);
        await expect(page.locator('main, #app h1').first()).toBeVisible();
        const list = await hits(page, RULES);
        const headings = await page.locator('h1').count();
        if (headings !== 1) list.push(`${headings} h1`);
        if (list.length) found[path] = [...new Set(list)].slice(0, 8);
    }
    return found;
}

test('fields, buttons and links on the public pages have names, and each page has one h1', async ({ page }) => {
    test.setTimeout(180_000);
    expect(await check(page, PUBLIC_PAGES)).toEqual({});
});

test('the same for the pages behind sign-in', async ({ page }) => {
    test.setTimeout(120_000);
    await signIn(page);
    expect(await check(page, ['/', '/list', '/list?view=table', '/settings', '/playlists', '/playlists/create', '/import', '/schedule', '/anime/airing-e2e-show'])).toEqual({});
});

test('in the list entry dialog a click on a label goes to its field', async ({ page }) => {
    await signIn(page);
    await page.goto('/anime/airing-e2e-show');
    await page.getByRole('button', { name: 'Add to List' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: '+ Add Notes' }).click();
    expect(await hits(page, RULES.filter((rule) => rule !== 'page-has-heading-one'))).toEqual([]);
    for (const [label, role] of [['Status', 'combobox'], ['Progress', 'spinbutton'], ['Notes', 'textbox']] as const) {
        await dialog.locator('label', { hasText: label }).click();
        await expect(dialog.getByRole(role, { name: label })).toBeFocused();
    }
});

test('moods, tabs and filters say which one is on', async ({ page }) => {
    await page.goto('/');
    const mood = page.getByRole('button', { name: /Cozy & slow/ });
    await expect(mood).toHaveAttribute('aria-pressed', 'false');
    await mood.click();
    await expect(mood).toHaveAttribute('aria-pressed', 'true');

    await page.goto('/top');
    await expect(page.getByRole('link', { name: 'Top Rated' })).toHaveAttribute('aria-current', 'page');
    await expect(page.getByRole('link', { name: 'Most Popular' })).not.toHaveAttribute('aria-current', 'page');

    await page.goto('/anime/airing-e2e-show');
    await expect(page.getByRole('button', { name: 'Schedule', exact: true })).toHaveAttribute('aria-pressed', 'true');
});

test('the status menu says that it is open, and Escape closes it', async ({ page }) => {
    await signIn(page, 'tracker-e2e@example.com');
    await page.goto('/anime/track-e2e-first');
    const button = page.getByRole('button', { name: 'Watching', exact: true }).first();
    await expect(button).toHaveAttribute('aria-expanded', 'false');
    await button.click();
    await expect(button).toHaveAttribute('aria-expanded', 'true');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Escape');
    await expect(button).toHaveAttribute('aria-expanded', 'false');
    await expect(button).toBeFocused();
});

test('tabbing back never leaves focus under the header', async ({ page }) => {
    test.setTimeout(60_000);
    await signIn(page);
    for (const path of ['/list', '/settings']) {
        await page.goto(path);
        await expect(page.locator('main')).toBeVisible();
        for (let i = 0; i < 45; i++) await page.keyboard.press('Tab');
        for (let i = 0; i < 40; i++) {
            await page.keyboard.press('Shift+Tab');
            const hidden = await page.evaluate(() => {
                const el = document.activeElement as HTMLElement;
                if (!el || el === document.body || el.closest('nav')) return null;
                const { top, bottom } = el.getBoundingClientRect();
                return bottom <= 65 ? `${el.outerHTML.slice(0, 80)} at ${top}` : null;
            });
            expect(hidden, path).toBeNull();
        }
    }
});

test('links that look like buttons are one tab stop each', async ({ page }) => {
    await signIn(page, 'playlist-e2e@example.com');
    await page.goto('/playlists');
    await expect(page.getByRole('link', { name: 'Create Playlist' })).toBeVisible();
    await expect(page.locator('a button, button a')).toHaveCount(0);
});
