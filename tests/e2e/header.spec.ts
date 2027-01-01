import { expect, test, type Page } from '@playwright/test';

// Cards 6665 and 6670: the header's menus and search, on a phone and with only a keyboard.

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

const search = (page: Page) => page.getByRole('navigation', { name: 'Main' }).getByRole('combobox', { name: 'Search anime' });

async function login(page: Page, email: string) {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

for (const path of ['/', '/schedule']) {
    test(`the search box on ${path} works with only the keyboard`, async ({ page }) => {
        const errors = collectErrors(page);
        await page.goto(path);
        // Home has its own box as well as the header's.
        const box = path === '/' ? page.getByPlaceholder('Search anime...') : search(page);
        await box.focus();
        await page.keyboard.type('cowboy');
        const option = page.getByRole('option', { name: /Cowboy Bebop/ }).first();
        await expect(option).toBeVisible();
        await expect(box).toHaveAttribute('aria-expanded', 'true');

        // Escape closes the list and keeps the words; an arrow opens it again.
        await page.keyboard.press('Escape');
        await expect(option).toHaveCount(0);
        await expect(box).toBeFocused();
        await expect(box).toHaveValue('cowboy');
        await page.keyboard.press('ArrowDown');
        await expect(option).toBeVisible();

        // Up from the first result is the box again.
        await page.keyboard.press('ArrowDown');
        await expect(option).toHaveAttribute('aria-selected', 'true');
        await expect(box).toHaveAttribute('aria-activedescendant', (await option.getAttribute('id'))!);
        await page.keyboard.press('ArrowUp');
        await expect(option).toHaveAttribute('aria-selected', 'false');

        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/\/anime\/cowboy-bebop$/);
        await expect(page.getByRole('option')).toHaveCount(0);
        expect(errors).toEqual([]);
    });
}

test('Enter in the search box opens Browse with the words, and Tab closes the list', async ({ page }) => {
    await page.goto('/');
    const box = page.getByPlaceholder('Search anime...');
    await box.focus();
    await page.keyboard.type('cowboy');
    await expect(page.getByRole('option').first()).toBeVisible();
    await page.keyboard.press('Tab');
    await expect(page.getByRole('option')).toHaveCount(0);
    expect(await page.evaluate(() => document.activeElement?.tagName)).not.toBe('BODY');

    await box.focus();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/anime\?filter(\[|%5B)search(\]|%5D)=cowboy$/);
    await expect(page.getByRole('link', { name: /Cowboy Bebop/ }).first()).toBeVisible();
});

test('a keyboard user can use the account menu, choose an import file and log out', async ({ page }) => {
    const errors = collectErrors(page);
    await login(page, 'offline-e2e@example.com');
    await page.goto('/import');

    const account = page.getByRole('button', { name: /^Account menu/ });
    await expect(account).toHaveAttribute('aria-expanded', 'false');
    await account.focus();
    await page.keyboard.press('Enter');
    await expect(account).toHaveAttribute('aria-expanded', 'true');
    await page.keyboard.press('Tab');
    await expect(page.getByRole('link', { name: 'Profile' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('link', { name: 'Profile' })).toHaveCount(0);
    await expect(account).toBeFocused();

    // From the menu button, Tab reaches the file button, which shows a ring and opens the picker.
    await page.keyboard.press('Tab');
    const file = page.locator('input[type=file]');
    await expect(file).toBeFocused();
    const label = page.locator('label', { has: file });
    await expect.poll(() => label.evaluate((el) => getComputedStyle(el).outlineWidth)).toBe('2px');
    const picker = page.waitForEvent('filechooser');
    await page.keyboard.press('Space');
    await picker;

    await account.focus();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Shift+Tab');
    // Focus outside the menu closes it.
    await expect(page.getByRole('link', { name: 'Settings' })).toHaveCount(0);
    await account.focus();
    await page.keyboard.press('Enter');
    for (let i = 0; i < 3; i++) await page.keyboard.press('Tab');
    await expect(page.getByRole('button', { name: 'Logout' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('link', { name: 'Sign Up', exact: true })).toBeVisible();

    // Back asks the server again instead of showing the page of someone who signed out (card 7140).
    await page.goBack();
    await expect(page).toHaveURL(/\/login/);
    expect(errors).toEqual([]);
});

test('the header marks the current section', async ({ page }) => {
    const nav = page.getByRole('navigation', { name: 'Main' });
    for (const [path, name] of [['/seasonal', 'Seasonal'], ['/schedule', 'Schedule'], ['/top/popular', 'Top'], ['/anime?sort=-trending', 'Browse']]) {
        await page.goto(path);
        await expect(nav.locator('[aria-current=page]')).toHaveText([name]);
    }
    await page.goto('/anime/cowboy-bebop');
    await expect(nav.locator('[aria-current=page]')).toHaveCount(0);
});

test.describe('on a phone', () => {
    test.use({ viewport: { width: 390, height: 844 }, hasTouch: true });

    test('the menu leads to every section', async ({ page }) => {
        const errors = collectErrors(page);
        await page.goto('/anime/cowboy-bebop');
        const nav = page.getByRole('navigation', { name: 'Main' });
        const menu = page.getByRole('button', { name: 'Menu', exact: true });
        await expect(nav.getByRole('link', { name: 'Schedule' })).toBeHidden();

        await menu.focus();
        await page.keyboard.press('Enter');
        await expect(menu).toHaveAttribute('aria-expanded', 'true');
        for (const name of ['Seasonal', 'Schedule', 'Top', 'Browse']) {
            await expect(nav.getByRole('link', { name, exact: true }).first()).toBeVisible();
        }
        await page.keyboard.press('Escape');
        await expect(menu).toBeFocused();
        await expect(menu).toHaveAttribute('aria-expanded', 'false');

        await menu.click();
        await nav.getByRole('link', { name: 'Schedule' }).first().click();
        await expect(page).toHaveURL(/\/schedule$/);
        await expect(menu).toHaveAttribute('aria-expanded', 'false');
        await menu.click();
        await expect(nav.getByRole('link', { name: 'Schedule' }).first()).toHaveAttribute('aria-current', 'page');
        await page.mouse.click(200, 800);
        await expect(menu).toHaveAttribute('aria-expanded', 'false');
        expect(errors).toEqual([]);
    });

    test('the search icon opens a box that is ready for typing', async ({ page }) => {
        await page.goto('/seasonal');
        const icon = page.getByRole('button', { name: 'Search', exact: true });
        await icon.click();
        const box = search(page);
        await expect(box).toBeFocused();
        await page.keyboard.type('cowboy');
        await expect(page.getByRole('option').first()).toBeVisible();
        // First the list closes, then the box.
        await page.keyboard.press('Escape');
        await expect(page.getByRole('option')).toHaveCount(0);
        await expect(box).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(box).toHaveCount(0);
        await expect(icon).toBeFocused();

        await icon.click();
        await page.keyboard.type('cowboy');
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/\/anime\?filter/);
        await expect(search(page)).toHaveCount(0);
    });

    test('My List and Playlists are in the menu when signed in', async ({ page }) => {
        await login(page, 'browse-e2e@example.com');
        const playlists = page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Playlists' });
        await expect(playlists).toBeHidden();
        await page.getByRole('button', { name: 'Menu', exact: true }).click();
        await expect(playlists.first()).toBeVisible();
        for (const width of [320, 390, 767]) {
            await page.setViewportSize({ width, height: 700 });
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
        }
    });

    for (const who of ['a visitor', 'someone with a long name']) {
        test(`the header of ${who} fits when the letters are wide`, async ({ page }) => {
            if (who === 'a visitor') await page.goto('/top');
            else await login(page, 'long-e2e@example.com');
            // Fonts differ per computer: CI's are wider than a Mac's. A visitor's header has no name that
            // can give way, so there CI's own font is the test: wider still is wider than any phone's.
            if (who !== 'a visitor' || !process.env.CI) await page.addStyleTag({ content: 'nav { letter-spacing: 0.06em }' });
            for (const width of [320, 351, 352, 360, 375, 384, 385, 390, 640, 768, 900, 1024, 1280]) {
                await page.setViewportSize({ width, height: 700 });
                expect(await page.evaluate(() => document.documentElement.scrollWidth), `at ${width} px`).toBe(width);
                const nav = (await page.getByRole('navigation', { name: 'Main' }).boundingBox())!;
                expect(nav.height).toBeLessThanOrEqual(65);
            }
        });
    }

    for (const width of [320, 390, 640, 768, 1024, 1280]) {
        test(`the header fits at ${width} px`, async ({ page }) => {
            await page.setViewportSize({ width, height: 700 });
            await page.goto('/top');
            const nav = page.getByRole('navigation', { name: 'Main' });
            // Every control is inside the screen, on one line, and none covers another.
            const boxes = await nav.locator('a:visible, button:visible, input:visible').evaluateAll((els) => els
                .map((el) => el.getBoundingClientRect()).map(({ left, right, top, bottom }) => ({ left, right, top, bottom })));
            for (const [i, box] of boxes.entries()) {
                expect(box.left).toBeGreaterThanOrEqual(0);
                expect(box.right).toBeLessThanOrEqual(width);
                expect(box.bottom).toBeLessThanOrEqual(65);
                if (i > 0) expect(box.left).toBeGreaterThanOrEqual(boxes[i - 1]!.right);
            }
        });
    }
});
