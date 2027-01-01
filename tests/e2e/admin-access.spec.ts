import { expect, test } from '@playwright/test';

// Card 7162: making somebody an admin asks for the admin's own password.
test('an admin gives access and takes it back, with a password', async ({ page }) => {
    const errors: string[] = [];
    // The wrong password answers 422, which Chrome logs by itself.
    page.on('console', (msg) => {
        if (msg.type() === 'error' && !msg.text().includes('status of 422')) errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));

    await page.goto('/login');
    await page.locator('#email').fill('e2e-admin@example.com');
    await page.locator('#password').fill('e2e-password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);

    await page.goto('/admin/users');
    await page.getByPlaceholder('Search by name').fill('e2e-admin');
    await expect(page.getByRole('row')).toHaveCount(2);
    await expect(page.getByRole('row', { name: /@e2e-admin/ })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Revoke Admin', exact: true })).toHaveCount(0);

    await page.goto('/admin/users');
    await page.getByPlaceholder('Search by name').fill('offline-e2e');
    await expect(page.getByRole('row')).toHaveCount(2);
    const row = page.getByRole('row', { name: /@offline-e2e/ });
    const dialog = page.getByRole('dialog');

    await row.getByRole('button', { name: 'Make Admin', exact: true }).click();
    await dialog.getByLabel('Your password', { exact: true }).fill('wrong');
    await dialog.getByRole('button', { name: 'Make admin', exact: true }).click();
    await expect(dialog.getByText('The password is incorrect.')).toBeVisible();
    await dialog.getByLabel('Your password', { exact: true }).fill('e2e-password');
    await dialog.getByRole('button', { name: 'Make admin', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(row.getByText('ADMIN', { exact: true })).toBeVisible();

    await row.getByRole('button', { name: 'Revoke Admin', exact: true }).click();
    await dialog.getByLabel('Your password', { exact: true }).fill('e2e-password');
    await dialog.getByRole('button', { name: 'Revoke admin', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(row.getByText('ADMIN', { exact: true })).toHaveCount(0);

    expect(errors).toEqual([]);
});
