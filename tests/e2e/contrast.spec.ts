import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

// Cards 6684 and 6706: text at 4.5:1, field outlines at 3:1, links in sentences you can
// tell apart without colour, and indigo as the one accent.
const axe = readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf8');

const PAGES = [
    '/', '/anime', '/anime/airing-e2e-show', '/seasonal', '/top', '/top/popular', '/schedule', '/people', '/studios',
    '/login', '/register', '/forgot-password', '/welcome', '/contact', '/about', '/how-it-works', '/alternatives', '/developers', '/terms', '/privacy',
    '/blog', '/blog/welcome-to-the-anitrack-blog', '/user/shelf-e2e', '/user/shelf-e2e/list', '/nope',
];

async function hits(page: Page, rules: string[]): Promise<string[]> {
    // evaluate() isn't bound by the page's CSP, a <script> tag would be.
    await page.evaluate(axe);
    return page.evaluate(async (values) => {
        const run = (window as unknown as { axe: { run: (c: unknown, o: unknown) => Promise<{ violations: { id: string, nodes: { html: string, any: { message: string }[] }[] }[] }> } }).axe.run;
        const { violations } = await run(document, { runOnly: { type: 'rule', values }, resultTypes: ['violations'] });
        return violations.flatMap((v) => v.nodes.map((n) => `${v.id}: ${n.html.slice(0, 160)} (${n.any[0]?.message.slice(0, 130)})`));
    }, rules);
}

test('text on the public pages has enough contrast, and links in sentences are underlined', async ({ page }) => {
    test.setTimeout(180_000);
    await page.emulateMedia({ reducedMotion: 'reduce' });
    const found: Record<string, string[]> = {};
    for (const path of PAGES) {
        const response = await page.goto(path);
        // A page that isn't there would pass without a check.
        expect(response?.status(), path).toBe(path === '/nope' ? 404 : 200);
        await expect(page.locator('main, #app h1').first()).toBeVisible();
        const list = await hits(page, ['color-contrast', 'link-in-text-block']);
        if (list.length) found[path] = [...new Set(list)].slice(0, 8);
    }
    expect(found).toEqual({});
});

// sRGB colours come back as rgb(), Tailwind's own palette as oklch(): a canvas turns both into numbers.
const contrast = (page: Page, selector: string, property: 'borderTopColor' | 'backgroundColor') => page.locator(selector).first().evaluate((el, prop) => {
    const ctx = document.createElement('canvas').getContext('2d', { willReadFrequently: true })!;
    const luminance = (color: string) => {
        ctx.clearRect(0, 0, 1, 1);
        ctx.fillStyle = color;
        ctx.fillRect(0, 0, 1, 1);
        const [r, g, b] = [...ctx.getImageData(0, 0, 1, 1).data].slice(0, 3).map((v) => (v / 255 <= 0.04045 ? v / 255 / 12.92 : ((v / 255 + 0.055) / 1.055) ** 2.4));
        return 0.2126 * r! + 0.7152 * g! + 0.0722 * b!;
    };
    let behind = el.parentElement!;
    while (behind.parentElement && getComputedStyle(behind).backgroundColor === 'rgba(0, 0, 0, 0)') behind = behind.parentElement;
    const [a, b] = [luminance(getComputedStyle(el)[prop]), luminance(getComputedStyle(behind).backgroundColor)].sort((x, y) => y - x);
    return (a! + 0.05) / (b! + 0.05);
}, property);

test('empty fields have an outline you can see', async ({ page }) => {
    for (const [path, field] of [['/login', '#email'], ['/register', '#username'], ['/contact', '#message'], ['/', 'input[placeholder="Search anime..."]'], ['/anime', '[data-ui="select"]'], ['/people', 'input[placeholder="Search voice actors..."]']] as const) {
        await page.goto(path);
        await expect(page.locator(field).first()).toBeVisible();
        // Not the focused one: focus has its own colour.
        await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
        await expect.poll(() => contrast(page, field, 'borderTopColor'), { message: `${path} ${field}` }).toBeGreaterThanOrEqual(3);
    }
});

test('main buttons are indigo with white text, in two heights', async ({ page }) => {
    const main = [['/login', 'Login', 42], ['/register', 'Sign Up', 42], ['/contact', 'Send message', 42]] as const;
    for (const [path, name, height] of main) {
        await page.goto(path);
        const button = page.locator('main').getByRole('button', { name, exact: true });
        await expect(button).toHaveCSS('background-color', 'rgb(79, 70, 229)');
        await expect(button).toHaveCSS('color', 'rgb(255, 255, 255)');
        await expect(button).toHaveCSS('border-radius', '8px');
        expect((await button.boundingBox())!.height).toBe(height);
    }
    // In the header the same button is a link, and the small size.
    const signUp = page.getByRole('navigation').getByRole('link', { name: 'Sign Up' });
    await expect(signUp).toHaveCSS('background-color', 'rgb(79, 70, 229)');
    expect((await signUp.boundingBox())!.height).toBe(36);
});

test('a score on a cover has a dark plate behind it', async ({ page }) => {
    await page.goto('/anime');
    const badge = page.locator('[data-ui="score"]').first();
    await expect(badge).toBeVisible();
    expect(await badge.evaluate((el) => {
        const ctx = document.createElement('canvas').getContext('2d')!;
        ctx.fillStyle = getComputedStyle(el).backgroundColor;
        ctx.fillRect(0, 0, 1, 1);
        return ctx.getImageData(0, 0, 1, 1).data[3]! / 255;
    })).toBeGreaterThanOrEqual(0.89);
});
