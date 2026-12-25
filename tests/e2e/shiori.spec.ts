import { expect, test, type Page } from '@playwright/test';
import { changeProps } from './pageProps';

// Card 7082: AniTrack's mascot at the top of home and /seasonal. ShioriPictureTest checks which
// picture belongs to which day; this checks that it arrives, in the right size.
const pictures = (page: Page) => {
    const asked: string[] = [];
    page.on('request', (request) => {
        const { pathname } = new URL(request.url());
        if (pathname.startsWith('/shiori/')) asked.push(pathname);
    });
    return asked;
};
const loaded = (page: Page) => page.locator('[data-test="shiori"] img')
    .evaluate((img: HTMLImageElement) => img.complete && img.naturalWidth > 100);

for (const [screen, width, size] of [['a phone', 390, 640], ['a wide screen', 1366, 1280]] as const) {
    test(`${screen} downloads one picture of its own size`, async ({ page }) => {
        const errors: string[] = [];
        page.on('console', (message) => { if (message.type() === 'error') errors.push(message.text()); });
        const asked = pictures(page);
        await page.setViewportSize({ width, height: 800 });

        await changeProps(page, '/', (props) => { props.shiori = 'halloween'; });
        await page.goto('/');
        await expect.poll(() => loaded(page)).toBe(true);
        expect(asked).toEqual([`/shiori/halloween-${size}.webp`]);

        asked.length = 0;
        await page.goto('/seasonal?year=2026&season=SPRING');
        await expect.poll(() => loaded(page)).toBe(true);
        expect(asked).toEqual([`/shiori/spring-${size}.webp`]);
        // Another season, without a full page load.
        await page.getByRole('link', { name: /Summer/ }).or(page.getByRole('button', { name: /Summer/ })).first().click();
        await expect.poll(() => asked.at(-1)).toBe(`/shiori/summer-${size}.webp`);
        expect(errors).toEqual([]);
    });
}

test('the search list opens over the rest of home', async ({ page }) => {
    await page.goto('/');
    await page.locator('[data-test="shiori"]').getByRole('combobox', { name: 'Search anime' }).fill('cowboy');
    // A click that lands on something else fails here.
    await page.getByRole('option', { name: /Cowboy Bebop/ }).first().click();
    await expect(page.getByRole('heading', { level: 1, name: 'Cowboy Bebop' })).toBeVisible();
});
