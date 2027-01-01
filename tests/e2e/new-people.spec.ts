import { devices, expect, test, type Page } from '@playwright/test';

// Card 6688: a guest who signs in or up comes back to the page they were on, and an empty
// list has a next step. Cards 6692 and 8607: the front page only promises what is there.

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

let accounts = 0;
async function signUp(page: Page) {
    const id = `${Date.now()}${accounts++}`;
    await page.locator('#name').fill('New Person');
    await page.locator('#username').fill(`new${id}`);
    await page.locator('#email').fill(`new${id}@example.com`);
    await page.locator('#password').fill('a-long-test-password-1');
    await page.locator('#password_confirmation').fill('a-long-test-password-1');
    await page.getByRole('button', { name: 'Sign Up' }).click();
}

const nav = (page: Page) => page.getByRole('navigation').first();

for (const [name, options] of Object.entries({
    desktop: {},
    phone: { viewport: devices['Pixel 7'].viewport },
})) {
    test.describe(`on a ${name}`, () => {
        test.use(options);

        test('the header login comes back to the same page, search words included', async ({ page }) => {
            const errors = collectErrors(page);
            await page.goto('/anime?search=bebop');
            await nav(page).getByRole('link', { name: 'Login' }).click();
            // Between login and sign-up the place to go back to is kept.
            await nav(page).getByRole('link', { name: 'Sign Up' }).click();
            await expect(page.getByRole('heading', { name: 'Create Account' })).toBeVisible();
            await nav(page).getByRole('link', { name: 'Login' }).click();
            await expect(page.getByRole('heading', { name: 'Login' })).toBeVisible();

            await page.locator('#email').fill('e2e@example.com');
            await page.locator('#password').fill('e2e-password');
            await page.getByRole('button', { name: 'Login', exact: true }).click();
            await expect(page).toHaveURL(/\/anime\?search=bebop$/);
            expect(errors).toEqual([]);
        });

        test('a guest gets the Add to List button, signs up and is back; the empty list has a next step', async ({ page }) => {
            const errors = collectErrors(page);
            await page.goto('/anime/cowboy-bebop');
            await expect(page.getByRole('link', { name: 'Create a free account' })).toHaveAttribute('href', /\/register\?redirect=/);
            await expect(page.getByRole('link', { name: 'Sign in', exact: true })).toHaveAttribute('href', /\/login\?redirect=/);
            const add = page.getByRole('link', { name: 'Add to List' });
            const guestBox = await add.boundingBox();
            await add.click();
            await signUp(page);
            await expect(page).toHaveURL(/\/anime\/cowboy-bebop$/);

            // The member's button is in the same place, and the same size.
            const memberBox = await page.getByRole('button', { name: 'Add to List' }).boundingBox();
            expect(Math.abs(memberBox!.x - guestBox!.x)).toBeLessThan(2);
            expect(Math.abs(memberBox!.width - guestBox!.width)).toBeLessThan(2);
            expect(Math.abs(memberBox!.height - guestBox!.height)).toBeLessThan(2);

            await page.goto('/list');
            await expect(page.getByText('Your list is empty')).toBeVisible();
            await expect(page.getByLabel('Search this list')).toHaveCount(0);
            await expect(page.getByText('Avg score')).toHaveCount(0);
            await expect(page.getByRole('button', { name: /^Watching/ })).toHaveCount(0);
            await page.getByRole('link', { name: 'Import from MyAnimeList' }).click();
            await expect(page).toHaveURL(/\/import$/);
            await page.goto('/list');
            await page.getByRole('link', { name: 'Browse anime', exact: true }).click();
            await expect(page).toHaveURL(/\/anime$/);

            // With one title, the other tabs say why they are empty.
            await page.goto('/anime/cowboy-bebop');
            await page.getByRole('button', { name: 'Add to List' }).click();
            await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
            await expect(page.getByRole('alert').filter({ hasText: 'Added to List' })).toBeVisible();
            await page.goto('/list?status=dropped');
            await expect(page.getByText('Nothing in Dropped')).toBeVisible();
            await expect(page.getByLabel('Search this list')).toBeVisible();
            expect(errors).toEqual([]);
        });
    });
}

test('/welcome leads to the front page, which only promises what is there, with sharp covers', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/welcome');
    await expect(page).toHaveURL(/:\d+\/$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Find your next anime' })).toBeVisible();
    // Titles to click come before everything else, the words after them.
    await expect(page.locator('main h2').first()).toHaveText('Trending this week');
    await expect(page.getByText('See when the next episode airs', { exact: false })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Share your list with friends' })).toBeVisible();
    await expect(page.getByText(/get notified|side-by-side|compare lists/i)).toHaveCount(0);

    // The only seeded title with a cover, and only a large one.
    await page.getByPlaceholder('Search anime...').fill('Airing E2E');
    await page.keyboard.press('Enter');
    const cover = page.getByRole('img', { name: 'Airing E2E Show' });
    await expect(cover).toHaveAttribute('src', /shiori-192\.png\?cover/);

    await page.goto('/people');
    await expect(page.getByText(/Browse [\d,]+ voice actors\./)).toBeVisible();
    for (const path of ['/about', '/alternatives']) {
        const response = await page.goto(path);
        if (response?.status() === 200) {
            await expect(page.getByText(/AniList import|from MyAnimeList (and|or) AniList/)).toHaveCount(0);
        }
    }
    expect(errors.filter((e) => !e.includes('404'))).toEqual([]);
});
