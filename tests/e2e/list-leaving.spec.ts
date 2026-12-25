import { expect, test, type Page } from '@playwright/test';

// Card 7024: a change that is on the screen is saved, also when the page is left before the
// change ahead of it has been answered. Seeded: quick-e2e, watching, 2 of 12.
// The page goes to about:blank, not to a reload: `artisan serve` answers one request at a time,
// so a reload waits for the saves and hides the problem. No page.route() either: it holds the
// requests in the browser, and leaving the page would drop them.
const SHOW = '/anime/leaving-e2e-show';

async function open(page: Page) {
    await page.goto(SHOW);
    await expect(page.getByRole('button', { name: '+1 episode' })).toBeVisible();
}

/** Loads the page until it shows this: the last save can still be on its way. */
async function expectSaved(page: Page, text: string) {
    await expect(async () => {
        await open(page);
        await expect(page.getByText(text, { exact: true }).first()).toBeVisible({ timeout: 500 });
    }).toPass({ timeout: 8000 });
}

test('changes made just before leaving the page are saved, once', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#email').fill('quick-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);

    // Three presses at once: the first is on its way, the other two are waiting.
    await open(page);
    await page.getByRole('button', { name: '+1 episode' }).evaluate((button: HTMLButtonElement) => {
        button.click();
        button.click();
        button.click();
        location.href = 'about:blank';
    });
    await page.waitForURL('about:blank');
    await expectSaved(page, '5 / 12');

    // Two statuses: the last one counts.
    await page.getByRole('button', { name: 'Watching', exact: true }).click();
    await page.getByRole('button', { name: 'On Hold', exact: true }).evaluate((button: HTMLButtonElement) => {
        const bar = button.closest('.relative')!;
        const drawn = () => new Promise((resolve) => setTimeout(resolve));
        // Not awaited by the test: the page is gone at the end of it.
        void (async () => {
            button.click();
            await drawn();
            bar.querySelector('button')!.click();
            await drawn();
            [...bar.querySelectorAll('button')].find((other) => other.textContent!.trim() === 'Dropped')!.click();
            location.href = 'about:blank';
        })();
    });
    await page.waitForURL('about:blank');
    await expectSaved(page, 'Dropped');

    // Nothing was counted twice.
    await page.waitForTimeout(500);
    await open(page);
    await expect(page.getByText('5 / 12')).toBeVisible();
});
