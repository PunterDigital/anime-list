import { expect, test, type Page } from '@playwright/test';

// Card 6715: messages you can read over any banner, that don't pile up and leave the header
// and a dialog's close button free.
async function signIn(page: Page, email: string) {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill('password');
    await page.locator('main').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

const alerts = (page: Page) => page.locator('[data-ui="toast-message"]');

test('a save that keeps failing shows one message, and the dialog can still be closed on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'shelf-e2e@example.com');
    await page.route('**/api/list', (route) => (route.request().method() === 'POST' ? route.fulfill({ status: 500, json: { message: 'No' } }) : route.fallback()));
    await page.goto('/anime/airing-e2e-show');
    await page.getByRole('button', { name: 'Add to List' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add to List' });
    const save = dialog.getByRole('button', { name: 'Save' });
    for (let i = 0; i < 5; i++) {
        const answered = page.waitForResponse((r) => r.request().method() === 'POST');
        // The keyboard: the message may lie over the button.
        await save.focus();
        await page.keyboard.press('Enter');
        await answered;
        await expect(save).toBeEnabled();
    }
    await expect(alerts(page)).toHaveCount(1);
    await expect(alerts(page)).toContainText('Failed to save');

    // Nothing shines through, and it's below the site's header.
    await expect(alerts(page)).toHaveCSS('opacity', '1');
    expect(await alerts(page).evaluate((el) => {
        const ctx = document.createElement('canvas').getContext('2d')!;
        ctx.fillStyle = getComputedStyle(el).backgroundColor;
        ctx.fillRect(0, 0, 1, 1);
        return ctx.getImageData(0, 0, 1, 1).data[3];
    })).toBe(255);
    const box = (await alerts(page).boundingBox())!;
    expect(box.y).toBeGreaterThan(64);
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(390);

    // Playwright refuses a click on a covered button.
    await dialog.getByRole('button', { name: 'Close' }).click();
    await expect(dialog).toHaveCount(0);
});

test('saving Settings shows one green message, below the header, every time', async ({ page }) => {
    await signIn(page, 'shelf-e2e@example.com');
    await page.goto('/settings');
    const saved = page.getByText('Profile updated successfully.');
    for (let i = 0; i < 2; i++) {
        await page.getByRole('button', { name: 'Save Profile' }).click();
        await expect(saved).toHaveCount(1);
        await expect(alerts(page)).toHaveCount(1);
        await expect(alerts(page)).toHaveCSS('color', 'rgb(34, 197, 94)');
        expect((await alerts(page).boundingBox())!.y).toBeGreaterThanOrEqual(64);
        await alerts(page).getByRole('button', { name: 'Close' }).click();
        await expect(alerts(page)).toHaveCount(0);
    }
});
