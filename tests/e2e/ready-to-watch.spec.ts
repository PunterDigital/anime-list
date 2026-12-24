import { expect, test, type Page } from '@playwright/test';

// Card 6603: "Ready to Watch", for something downloaded but not started. Seeded: the flag is
// on for offline-e2e only.
function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

async function signIn(page: Page, email: string) {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

test('an anime can be ready to watch, on the anime page, the list and the profile', async ({ page, browser }) => {
    const errors = collectErrors(page);
    await signIn(page, 'offline-e2e@example.com');

    await page.goto('/anime/kumo-e2e-show');
    await page.getByRole('button', { name: 'Add to List' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add to List' });
    await dialog.getByRole('combobox', { name: 'Status' }).click();
    const options = page.getByRole('option');
    await expect(options).toHaveText(['Watching', 'Ready to Watch', 'Completed', 'On Hold', 'Dropped', 'Plan to Watch']);
    await options.filter({ hasText: 'Ready to Watch' }).click();
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toHaveCount(0);

    // The anime page's own menu: away and back.
    await page.reload();
    const menu = page.getByRole('button', { name: 'Ready to Watch', exact: true });
    await menu.click();
    await page.getByRole('button', { name: 'Plan to Watch', exact: true }).click();
    await page.getByRole('button', { name: 'Plan to Watch', exact: true }).click();
    await page.getByRole('button', { name: 'Ready to Watch', exact: true }).click();
    await expect(menu).toBeVisible();
    await expect(page.getByRole('button', { name: 'Plan to Watch', exact: true })).toHaveCount(0);

    // Its tab comes right after Watching, and the address opens on it.
    await page.goto('/list?status=ready_to_watch');
    await expect(page.getByRole('button', { name: /^(All|Watching|Ready to Watch|Completed|Plan to Watch|On Hold|Dropped) \d+$/ }))
        .toHaveText([/^\s*All/, /^\s*Watching/, /^\s*Ready to Watch\s*1/, /^\s*Completed/, /^\s*Plan to Watch\s*0/, /^\s*On Hold/, /^\s*Dropped/]);
    await expect(page.getByText('Kumo E2E Show').first()).toBeVisible();
    await page.getByRole('button', { name: /^Watching 0$/ }).click();
    await expect(page.getByText('Kumo E2E Show')).toHaveCount(0);

    // A visitor without the flag still sees what is on the list.
    const guest = await (await browser.newContext()).newPage();
    const guestErrors = collectErrors(guest);
    await guest.goto('/user/offline-e2e');
    await expect(guest.getByText('Ready to Watch')).toBeVisible();
    await guest.goto('/user/offline-e2e/list');
    await guest.getByRole('button', { name: 'Ready to Watch (1)' }).click();
    await expect(guest.getByText('Kumo E2E Show').first()).toBeVisible();
    await guest.context().close();

    expect([...errors, ...guestErrors]).toEqual([]);
});

test('without the flag the status is nowhere to pick', async ({ page }) => {
    const errors = collectErrors(page);
    await signIn(page, 'shelf-e2e@example.com');

    await page.goto('/anime/kumo-e2e-show');
    await page.getByRole('button', { name: 'Add to List' }).click();
    await page.getByRole('dialog').getByRole('combobox', { name: 'Status' }).click();
    await expect(page.getByRole('option')).toHaveText(['Watching', 'Completed', 'On Hold', 'Dropped', 'Plan to Watch']);

    // The address asks for a tab that isn't there: the whole list shows.
    await page.goto('/list?status=ready_to_watch');
    await expect(page.getByRole('button', { name: /^All 125$/ })).toBeVisible();
    await expect(page.getByText('Shelf E2E 125').first()).toBeVisible();
    await expect(page.getByText('Ready to Watch')).toHaveCount(0);
    expect(errors).toEqual([]);
});
