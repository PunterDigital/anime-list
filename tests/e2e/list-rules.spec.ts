import { expect, test, type Page } from '@playwright/test';

// Statuses that follow the episodes (card 6668), field messages in the dialog (6677), and undo
// and unsaved changes (6673). Seeded: rules-e2e with an empty list, and Rules E2E Show (12 episodes).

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
    await page.locator('#email').fill('rules-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

const toast = (page: Page, text: string) => page.getByRole('alert').filter({ hasText: text });
const status = (page: Page, name: string) => page.getByRole('button', { name, exact: true });

test('episodes move the status along, impossible values say why, and Remove can be undone', async ({ page }) => {
    const errors = collectErrors(page);
    await signIn(page);
    await page.goto('/anime/rules-e2e-show');

    // Adding with more episodes than there are.
    await page.getByRole('button', { name: 'Add to List' }).click();
    const add = page.getByRole('dialog', { name: 'Add to List' });
    await add.getByLabel('Progress').fill('999');
    await add.getByRole('button', { name: 'Save' }).click();
    await expect(add.getByText('This anime has 12 episodes.')).toBeVisible();
    await expect(add.getByLabel('Progress')).toHaveAttribute('aria-invalid', 'true');
    await add.getByLabel('Progress').fill('');
    await add.getByLabel('Start Date').fill('2026-05-02');
    await add.getByLabel('Finish Date').fill('2026-05-01');
    await add.getByRole('button', { name: 'Save' }).click();
    await expect(add.getByText("The finish date can't be before the start date.")).toBeVisible();
    await add.getByLabel('Start Date').fill('');
    await add.getByLabel('Finish Date').fill('');
    await add.getByRole('button', { name: 'Save' }).click();
    await expect(add).toHaveCount(0);
    await expect(status(page, 'Plan to Watch')).toBeVisible();
    await expect(page.getByText('0 / 12')).toBeVisible();

    // The first episode starts it, the last one completes it.
    const more = page.getByRole('button', { name: '+1 episode' });
    await more.click();
    await expect(status(page, 'Watching')).toBeVisible();
    await expect(toast(page, 'Moved to Watching')).toContainText('Rules E2E Show');
    for (let i = 0; i < 11; i++) await more.click();
    await expect(status(page, 'Completed')).toBeVisible();
    const done = toast(page, 'Completed');
    await done.getByRole('button', { name: 'Add a score' }).click();
    const edit = page.getByRole('dialog', { name: 'Edit Entry' });
    await edit.getByRole('slider', { name: 'Score' }).focus();
    await page.keyboard.press('End');
    await edit.getByRole('button', { name: '+ Add Notes' }).click();
    await edit.getByLabel('Notes').fill('Loved the ending');
    await edit.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('★ 10')).toBeVisible();

    // Back to Watching keeps the episodes, also after a reload.
    await status(page, 'Completed').click();
    const saved = page.waitForResponse((r) => r.request().method() === 'PATCH');
    await status(page, 'Watching').click();
    await saved;
    await page.reload();
    await expect(status(page, 'Watching')).toBeVisible();
    await expect(page.getByText('12 / 12')).toBeVisible();

    // My List: closing with changes asks first, by keyboard too.
    await page.goto('/list');
    const card = page.locator('.group').filter({ hasText: 'Rules E2E Show' });
    await card.getByTitle('Edit entry').click();
    await edit.getByLabel('Notes').fill('Something else');
    await page.keyboard.press('Escape');
    await expect(edit.getByText("Your changes aren't saved.")).toBeVisible();
    await expect(edit.getByRole('button', { name: 'Keep editing' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(edit.getByLabel('Notes')).toHaveValue('Something else');
    await edit.getByRole('button', { name: 'Cancel' }).click();
    await edit.getByRole('button', { name: 'Discard' }).click();
    await expect(edit).toHaveCount(0);
    await card.getByTitle('Edit entry').click();
    await expect(edit.getByLabel('Notes')).toHaveValue('Loved the ending');
    await page.keyboard.press('Escape');
    await expect(edit).toHaveCount(0);

    // Removing: the focus is on Undo, and everything comes back.
    await card.getByTitle('Edit entry').click();
    await edit.getByRole('button', { name: 'Remove' }).click();
    await expect(card).toHaveCount(0);
    const undo = toast(page, 'Removed Rules E2E Show').getByRole('button', { name: 'Undo' });
    await expect(undo).toBeFocused();
    // Pointing at it or having the focus there keeps it open.
    await page.waitForTimeout(12_500);
    await page.keyboard.press('Enter');
    await expect(card).toContainText('12/12');
    await expect(toast(page, 'is back on your list')).toBeVisible();
    await page.reload();
    await expect(card).toContainText('★ 10');
    await card.getByTitle('Edit entry').click();
    await expect(edit.getByLabel('Notes')).toHaveValue('Loved the ending');
    await page.keyboard.press('Escape');

    // And on the anime page.
    await page.goto('/anime/rules-e2e-show');
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await edit.getByRole('button', { name: 'Remove' }).click();
    await expect(page.getByText('Not in your list')).toBeVisible();
    await toast(page, 'Removed Rules E2E Show').getByRole('button', { name: 'Undo' }).click();
    await expect(page.getByText('12 / 12')).toBeVisible();
    await expect(page.getByText('★ 10')).toBeVisible();

    // Chrome logs the two refused saves, and nothing else may show up.
    expect(errors.filter((error) => !error.includes('422'))).toEqual([]);
});
