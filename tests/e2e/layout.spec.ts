import { expect, test, type Page } from '@playwright/test';

// Cards 6721, 6694 and 6719: small layout breaks, measured at the widths where they happened.
const box = async (page: Page, selector: string) => (await page.locator(selector).first().boundingBox())!;

const noSidewaysScroll = (page: Page) => expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);

for (const width of [320, 390]) {
    test.describe(`${width} px wide`, () => {
        test.use({ viewport: { width, height: 844 } });

        test('a voice actor page starts with a small photo and the name next to it', async ({ page }) => {
            await page.goto('/people/voice-e2e');
            const name = page.getByRole('heading', { level: 1 });
            await expect(name).toBeVisible();
            const photo = await box(page, '[data-test="person-photo"]');
            const title = (await name.boundingBox())!;
            expect(photo.width).toBeLessThanOrEqual(130);
            expect(title.x).toBeGreaterThan(photo.x + photo.width);
            expect(Math.abs(title.y - photo.y)).toBeLessThan(10);
            // The facts too, and the roles start on the first screen.
            const facts = (await page.getByText('Born').boundingBox())!;
            expect(facts.x).toBeGreaterThan(photo.x + photo.width);
            expect((await page.getByRole('heading', { name: 'Voice Acting Roles' }).boundingBox())!.y).toBeLessThan(500);
            await noSidewaysScroll(page);
        });

        test('the avatar on a profile is round, and no tile sits alone', async ({ page }) => {
            await page.goto('/user/long-e2e');
            const avatar = await box(page, '[data-ui="avatar"]');
            expect(avatar.width).toBe(80);
            expect(avatar.height).toBe(80);
            const [total, mean] = await Promise.all(['Total Entries', 'Mean Score'].map(async (t) => (await page.getByText(t).locator('..').boundingBox())!));
            // The third tile is as wide as the two above it.
            expect(mean!.width).toBeGreaterThan(total!.width * 2);
            await noSidewaysScroll(page);
        });

        test('the season switcher stays on one line', async ({ page }) => {
            await page.goto('/seasonal');
            const title = page.getByRole('heading', { level: 2 }).first();
            const row = title.locator('..');
            await expect(row).toBeVisible();
            expect((await row.boundingBox())!.height).toBeLessThanOrEqual(40);
            // The buttons still say the year to a screen reader.
            await expect(row.getByRole('link').first()).toHaveAccessibleName(/\d{4}/);
            await noSidewaysScroll(page);
        });
    });
}

test('a long name is shortened in the header', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#email').fill('long-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('main').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await page.setViewportSize({ width: 768, height: 900 });
    await expect(page.locator('nav').first().getByText('Maximiliana')).toBeVisible();
    expect((await box(page, 'nav')).height).toBeLessThanOrEqual(65);
    await noSidewaysScroll(page);
});
