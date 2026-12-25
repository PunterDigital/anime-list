import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

// Card 6686: what a thumb has to hit on a phone. As shelf-e2e; nothing is saved.
const axe = readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf8');

test.use({ viewport: { width: 390, height: 844 }, hasTouch: true });

async function signIn(page: Page) {
    await page.goto('/login');
    await page.locator('#email').fill('shelf-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

/** Targets under 24 px that axe finds, in the whole page. */
async function smallTargets(page: Page): Promise<string[]> {
    // evaluate() isn't bound by the page's CSP, a <script> tag would be.
    await page.evaluate(axe);
    return page.evaluate(async () => {
        const { run } = (window as unknown as { axe: { run: (c: unknown, o: unknown) => Promise<{ violations: { nodes: { html: string }[] }[] }> } }).axe;
        const { violations } = await run(document, { runOnly: { type: 'rule', values: ['target-size'] } });
        return violations.flatMap((v) => v.nodes.map((n) => n.html.slice(0, 200)));
    });
}

const smallFields = (page: Page) => page.locator('input:not([type=checkbox], [type=radio], [type=file], [type=hidden]), select, textarea')
    .evaluateAll((fields) => fields.filter((f) => f.getClientRects().length && parseFloat(getComputedStyle(f).fontSize) < 16).map((f) => f.outerHTML.slice(0, 160)));

test('the score can be set with a tap near the line, and cleared', async ({ page }) => {
    await signIn(page);
    await page.goto('/list');
    await page.getByTitle('Edit entry').first().click();
    const dialog = page.getByRole('dialog');
    const score = dialog.getByRole('slider', { name: 'Score' });
    await expect(score).toHaveAttribute('aria-valuetext', 'No score');
    // The dialog grows while it opens.
    await expect.poll(() => dialog.evaluate((el) => getComputedStyle(el).transform)).toMatch(/none|matrix\(1, 0, 0, 1, 0, 0\)/);

    const slider = (await dialog.locator('[data-ui="slider"]').boundingBox())!;
    const middle = slider.y + slider.height / 2;
    const at = (value: number) => slider.x + (slider.width * value) / 10;
    expect(slider.height).toBeGreaterThanOrEqual(44);
    for (const [value, off] of [[7, 0], [3, 18], [9, -18]] as const) {
        await page.touchscreen.tap(at(value), middle + off);
        await expect(score).toHaveAttribute('aria-valuenow', String(value));
        await expect(dialog.getByText(`Score: ${value}`)).toBeVisible();
    }

    // A finger that starts to scroll there changes nothing.
    await dialog.locator('[data-ui="slider"]').evaluate((el, [x, y]) => {
        const event = (type: string) => new PointerEvent(type, { pointerId: 77, pointerType: 'touch', isPrimary: true, bubbles: true, cancelable: true, clientX: x, clientY: y });
        el.setPointerCapture = () => {};
        el.dispatchEvent(event('pointerdown'));
        el.dispatchEvent(event('pointercancel'));
        delete (el as Partial<HTMLElement>).setPointerCapture;
    }, [at(2), middle] as const);
    await expect(score).toHaveAttribute('aria-valuenow', '9');

    // A mouse drags, the keyboard steps, and "no score" is still there.
    await page.mouse.move(at(9), middle);
    await page.mouse.down();
    await page.mouse.move(at(5), middle + 60);
    await page.mouse.up();
    await expect(score).toHaveAttribute('aria-valuenow', '5');
    await page.keyboard.press('ArrowRight');
    await expect(score).toHaveAttribute('aria-valuenow', '6');
    await page.keyboard.press('Home');
    await expect(dialog.getByText('Score: none')).toBeVisible();

    expect(await smallTargets(page)).toEqual([]);
    expect(await smallFields(page)).toEqual([]);
});

test('no target under 24 px on My List and Settings, and no field an iPhone zooms in on', async ({ page }) => {
    for (const path of ['/', '/anime', '/login', '/register', '/welcome', '/people']) {
        await page.goto(path);
        await expect(page.locator('h1, main').first()).toBeVisible();
        expect(await smallFields(page), path).toEqual([]);
    }
    await signIn(page);
    for (const path of ['/list', '/list?view=compact', '/list?view=table', '/settings']) {
        await page.goto(path);
        await expect(page.locator('h1').first()).toBeVisible();
        expect(await smallTargets(page), path).toEqual([]);
        expect(await smallFields(page), path).toEqual([]);
    }
    const show = (await page.getByRole('button', { name: 'Show password' }).first().boundingBox())!;
    expect(Math.min(show.width, show.height)).toBeGreaterThanOrEqual(24);

    await page.goto('/anime/shelf-e2e-001');
    for (const name of ['+1 episode', 'Edit']) {
        expect((await page.getByRole('button', { name, exact: true }).boundingBox())!.height).toBeGreaterThanOrEqual(40);
    }
});
