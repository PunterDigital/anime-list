import { expect, test, type Page, type Request } from '@playwright/test';

// Runs against the second E2E server, which has the production Google tag ID
// (see playwright.config.ts). The tag's own scripts are fetched for real so it
// behaves as it does in production; every other request to a non-local host
// (page_view hits) is answered here with an empty 204 and never leaves the test.
const TAG_SCRIPTS = /^https:\/\/www\.googletagmanager\.com\/gtag\/(js|destination)\b/;

async function watchGoogle(page: Page, baseURL: string) {
    const local = new URL(baseURL).host;
    const requests: Request[] = [];
    const errors: string[] = [];
    await page.route('**/*', (route) => {
        const url = route.request().url();
        if (new URL(url).host === local) return route.continue();
        requests.push(route.request());
        if (TAG_SCRIPTS.test(url)) return route.continue();
        return route.fulfill({ status: 204, body: '' });
    });
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));

    /** The page of every page_view sent: one in the address, or several in the body. */
    const pageViews = () => requests
        .filter((r) => r.url().includes('/g/collect'))
        .flatMap((r) => {
            const shared = new URL(r.url()).searchParams;
            return (r.postData() || '').split(/\r?\n/).map((line) => {
                const own = new URLSearchParams(line);
                return { event: own.get('en') ?? shared.get('en'), at: own.get('dl') ?? shared.get('dl') };
            });
        })
        .filter((hit) => hit.event === 'page_view')
        .map((hit) => new URL(hit.at!).pathname);

    return { requests, errors, pageViews };
}

test('Analytics counts each page once, without CSP violations or Google Ads', async ({ page, baseURL }) => {
    const { requests, errors, pageViews } = await watchGoogle(page, baseURL!);

    await page.goto('/');
    await expect(page.getByPlaceholder('Search anime...').first()).toBeVisible();
    await expect.poll(pageViews, { timeout: 15_000 }).toEqual(['/']);

    // An in-site visit is a new page view without a page load.
    await page.getByRole('link', { name: 'Top', exact: true }).first().click();
    await expect(page).toHaveURL(/\/top$/);
    await expect.poll(pageViews, { timeout: 15_000 }).toEqual(['/', '/top']);

    expect(requests.map((r) => r.url()).filter((url) => /AW-|\/ccm\/|doubleclick|googleadservices/.test(url))).toEqual([]);
    expect(errors).toEqual([]);
});

// Card 7164: a script that is in a page stays there during in-site visits.
test('pages with a password have no outside script, also when you get there from another page', async ({ page, baseURL }) => {
    const { requests, errors, pageViews } = await watchGoogle(page, baseURL!);

    await page.goto('/top');
    await expect.poll(pageViews, { timeout: 15_000 }).toEqual(['/top']);

    await page.getByRole('link', { name: 'Login', exact: true }).first().click();
    await expect(page.locator('#password')).toBeVisible();
    await expect.poll(() => page.evaluate(() => 'dataLayer' in window)).toBe(false);
    requests.length = 0;

    // Signing in leads to a page that has the tag again.
    await page.locator('#email').fill('e2e@example.com');
    await page.locator('#password').fill('e2e-password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await expect.poll(() => page.evaluate(() => 'dataLayer' in window)).toBe(true);
    await expect.poll(() => pageViews().length, { timeout: 15_000 }).toBeGreaterThan(0);
    expect(pageViews()).not.toContain('/login');
    expect(errors).toEqual([]);
});

// Card 6403: on slow 3G the tag held the page back for 1.5 s or more.
test('the tag only downloads once the page can be used', async ({ page, baseURL }) => {
    const { requests } = await watchGoogle(page, baseURL!);
    const tagRequests = () => requests.filter((r) => TAG_SCRIPTS.test(r.url())).length;

    // Hold the app's own code back: the rest of the page is there, the tag must wait.
    let release = () => {};
    const held = new Promise<void>((resolve) => { release = resolve; });
    await page.route(/\/build\/assets\/app-.*\.js/, async (route) => {
        await held;
        await route.continue();
    });

    await page.goto('/', { waitUntil: 'commit' });
    await page.waitForTimeout(1_500);
    expect(tagRequests()).toBe(0);

    release();
    await expect.poll(tagRequests, { timeout: 15_000 }).toBeGreaterThan(0);
    // The browser lists a download only once it has finished.
    const tagStart = () => page.evaluate(() => performance.getEntriesByType('resource')
        .find((r) => r.name.includes('googletagmanager.com'))?.startTime ?? 0);
    await expect.poll(tagStart, { timeout: 15_000 }).toBeGreaterThan(0);
    const ready = await page.evaluate(() => performance.getEntriesByName('anitrack:ready')[0].startTime);
    expect(await tagStart()).toBeGreaterThan(ready);
});
