import { expect, test } from '@playwright/test';

// Card 6402: scripts/measure-3g.mjs reads `anitrack:ready` as "the page can be used",
// so the mark has to come once the page really answers.
test('the ready mark is set once, and search answers after it', async ({ page }) => {
    await page.goto('/');
    await page.waitForFunction(() => performance.getEntriesByName('anitrack:ready').length > 0);

    await page.getByPlaceholder(/search/i).first().fill('kumo');
    await expect(page.getByText('Kumo E2E Show').first()).toBeVisible();

    // An in-site visit doesn't mount the app again.
    await page.evaluate(() => { (window as unknown as { __same: boolean }).__same = true; });
    await page.getByRole('link', { name: 'Top', exact: true }).first().click();
    await expect(page).toHaveURL(/\/top$/);
    expect(await page.evaluate(() => ({
        same: (window as unknown as { __same?: boolean }).__same,
        marks: performance.getEntriesByName('anitrack:ready').length,
    }))).toEqual({ same: true, marks: 1 });
});
