import { devices, expect, test, type Page } from '@playwright/test';

// Runs on the SSR server (Playwright project `ssr`): Laravel with INERTIA_SSR_ENABLED=true
// and the built bootstrap/ssr/ssr.js. Seeded by database/seeders/E2ESeeder.php.
const ANIME = 'Cowboy Bebop';

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

// What the server put inside #app, before any JS runs. The page props (Inertia 3's
// `<script data-page="app" type="application/json">`, titles included) are left out.
function appHtml(html: string): string {
    const match = html.match(/<div data-server-rendered="true" id="app">([\s\S]*)<\/div>\s*<\/body>/);
    expect(match, 'the page has a server-rendered #app').not.toBeNull();
    return match![1];
}

// Each page with a search box placeholder only it renders, plus text it must contain.
const pages = [
    { path: '/', placeholder: 'Search anime...', text: 'AniTrack' },
    { path: '/anime', placeholder: 'Search by title...', text: ANIME },
];

for (const { path, placeholder, text } of pages) {
    test(`${path} arrives rendered and hydrates without errors`, async ({ page, request }) => {
        const response = await request.get(path);
        expect(response.status()).toBe(200);
        const html = appHtml(await response.text());
        expect(html).not.toContain('[object Promise]');
        expect(html).toContain(`placeholder="${placeholder}"`);
        expect(html).toContain(text);

        const errors = collectErrors(page);
        await page.goto(path);
        await expect(page.getByPlaceholder(placeholder).first()).toBeVisible();
        expect(errors).toEqual([]);
    });
}

// The SSR head brings the page's own title, and the root view's fallback title stays
// out, so crawlers that don't run JS read the right one (card 4242).
for (const { path, title } of [
    { path: '/login', title: 'Login — AniTrack' },
    { path: '/anime', title: 'Browse &amp; Search Anime — AniTrack' },
]) {
    test(`${path} arrives with one title, its own`, async ({ request }) => {
        const html = await (await request.get(path)).text();
        const titles = html.match(/<title[^>]*>[^<]*<\/title>/g) ?? [];
        expect(titles).toHaveLength(1);
        expect(titles[0]).toContain(`>${title}</title>`);
    });
}

test('an anime page arrives with its title and synopsis', async ({ page, request }) => {
    const path = '/anime/cowboy-bebop';
    const html = appHtml(await (await request.get(path)).text());
    expect(html).toMatch(new RegExp(`<h1[^>]*>\\s*${ANIME}`));
    expect(html).toContain('A story used by the end-to-end tests');
    // Card 6690: the facts are there without waiting for JavaScript.
    expect(html).toMatch(/data-test="anime-facts"(?:(?!<\/p>)[\s\S])*12 episodes · Finished/);

    const errors = collectErrors(page);
    await page.goto(path);
    await expect(page.getByRole('heading', { level: 1, name: ANIME })).toBeVisible();
    expect(errors).toEqual([]);
});

// Card 4476: the AniTrack rating is in the server HTML in both states, and hydrates cleanly.
for (const { slug, text } of [
    { slug: 'rated-e2e-show', text: '· 10 ratings' },
    { slug: 'unrated-e2e-show', text: 'No Rating Yet' },
]) {
    test(`/anime/${slug} arrives with its AniTrack rating`, async ({ page, request }) => {
        const html = appHtml(await (await request.get(`/anime/${slug}`)).text());
        expect(html).toContain('AniTrack rating');
        expect(html).toContain(text);
        if (slug === 'rated-e2e-show') expect(html).toMatch(/data-ui="score"[^>]*>\s*8\.4/);

        const errors = collectErrors(page);
        await page.goto(`/anime/${slug}`);
        await expect(page.locator('[data-test="anitrack-rating"]')).toContainText(text);
        expect(errors).toEqual([]);
    });
}

test('the sign-in link on an anime page and the login page keep the way back', async ({ page, request }) => {
    const animeHtml = appHtml(await (await request.get('/anime/cowboy-bebop')).text());
    expect(animeHtml).toMatch(/href="[^"]*\/login\?redirect=%2Fanime%2Fcowboy-bebop"/);

    const response = await request.get('/login?redirect=/anime/cowboy-bebop');
    expect(response.status()).toBe(200);
    const loginHtml = appHtml(await response.text());
    expect(loginHtml).not.toContain('[object Promise]');
    expect(loginHtml).toMatch(/<h1[^>]*>\s*Login/);
    expect(loginHtml).toMatch(/href="[^"]*\/register\?redirect=%2Fanime%2Fcowboy-bebop"/);

    const errors = collectErrors(page);
    await page.goto('/login?redirect=/anime/cowboy-bebop');
    await expect(page.getByRole('heading', { level: 1, name: 'Login' })).toBeVisible();
    expect(errors).toEqual([]);
});

// The error pages render inside the site layout (E2ESeeder turns the `error-pages` flag on).
for (const { path, status, heading, text } of [
    { path: '/no-such-page', status: 404, heading: "We couldn&#39;t find that page", text: 'Privacy Policy' },
    { path: '/anime/cowboy-bebop-the-movie', status: 404, heading: "We couldn&#39;t find that page", text: 'value="cowboy bebop the movie"' },
    { path: '/anime/hidden-e2e-show', status: 451, heading: 'This anime page is no longer available', text: 'Cowboy Bebop' },
]) {
    test(`the ${status} page for ${path} arrives rendered and hydrates without errors`, async ({ page, request }) => {
        const response = await request.get(path);
        expect(response.status()).toBe(status);
        const html = appHtml(await response.text());
        expect(html).not.toContain('[object Promise]');
        expect(html).toContain(heading);
        expect(html).toContain(text);
        expect(html).not.toContain('Hidden E2E Show');

        const errors: string[] = [];
        page.on('console', (msg) => {
            if (msg.type() === 'error' && !/status of (404|451)/.test(msg.text())) errors.push(msg.text());
        });
        page.on('pageerror', (err) => errors.push(err.message));
        await page.goto(path);
        await expect(page.getByRole('button', { name: 'Go back' })).toBeVisible();
        expect(errors).toEqual([]);
    });
}

// Card 4481: a blog post arrives rendered, with its meta tags and BlogPosting
// JSON-LD in the first HTML, so crawlers that don't run JS see all of it.
test('a blog post arrives rendered with its meta tags and JSON-LD', async ({ page, request, baseURL }) => {
    const slug = 'welcome-to-the-anitrack-blog';
    const response = await request.get(`/blog/${slug}`);
    expect(response.status()).toBe(200);
    const full = await response.text();

    const html = appHtml(full);
    expect(html).toContain('Welcome to the AniTrack Blog</h1>');
    expect(html).toContain('<h2>What to expect</h2>');

    const head = full.slice(0, full.indexOf('</head>'));
    const url = `${baseURL}/blog/${slug}`;
    expect(head).toMatch(/<title[^>]*>Welcome to the AniTrack Blog \(SEO\) — AniTrack<\/title>/);
    expect(head).toMatch(new RegExp(`<link[^>]+rel="canonical"[^>]+href="${url}"`));
    expect(head).toMatch(/<meta[^>]+name="description"[^>]+content="Seasonal picks, guides and news from AniTrack\."/);
    expect(head).toMatch(/<meta[^>]+property="og:title"[^>]+content="Welcome to the AniTrack Blog \(SEO\)"/);
    expect(head).toMatch(/<meta[^>]+property="og:type"[^>]+content="article"/);
    expect(head).toMatch(/<meta[^>]+name="twitter:card"/);

    const blocks = [...head.matchAll(/<script type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g)].map((m) => JSON.parse(m[1]));
    const posting = blocks.find((b) => b['@type'] === 'BlogPosting');
    expect(posting).toBeTruthy();
    expect(posting.headline).toBe('Welcome to the AniTrack Blog');
    expect(posting.author).toEqual({ '@type': 'Person', name: expect.any(String) });
    expect(posting.datePublished).toMatch(/^\d{4}-\d{2}-\d{2}T/);
    expect(posting.mainEntityOfPage['@id']).toBe(url);

    const errors = collectErrors(page);
    await page.goto(`/blog/${slug}`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Welcome to the AniTrack Blog');
    expect(errors).toEqual([]);
});

// Card 6716: what Discord, WhatsApp and X show for a shared link. One of each tag, in the
// first HTML; a page without its own gets the title, text and address from its <Head>.
function shareTags(html: string): Record<string, string> {
    const found: Record<string, string> = {};
    for (const [, name, content] of html.matchAll(/<meta (?:property|name)="((?:og|twitter):[^"]+)" content="([^"]*)">/g)) {
        expect(found[name!], `${name} is there once`).toBeUndefined();
        found[name!] = content!.replaceAll('&#039;', "'").replaceAll('&amp;', '&');
    }
    expect(html.match(/"(og|twitter):/g)).toHaveLength(Object.keys(found).length);
    return found;
}

test('shared links have a title, text and picture in the first HTML', async ({ request, baseURL }) => {
    const share = async (path: string) => shareTags(await (await request.get(path)).text());
    const site = {
        'og:site_name': 'AniTrack',
        'og:image': `${baseURL}/share/anitrack-3.jpg`,
        'og:image:width': '1200',
        'og:image:height': '630',
        'twitter:card': 'summary_large_image',
    };

    expect(await share('/')).toMatchObject({ ...site, 'og:title': 'AniTrack: find anime and track what you watch' });
    expect(await share('/anime?page=2')).toMatchObject({
        ...site,
        'og:title': 'Browse & Search Anime - Page 2 — AniTrack',
        'og:description': 'Browse, search and discover anime by title, genre, format, season, and more on AniTrack.',
        'og:url': `${baseURL}/anime?page=2`,
    });
    expect(await share('/schedule')).toMatchObject({ ...site, 'og:description': 'See what anime is airing this week on AniTrack.' });
    expect(await share('/playlist/watch-order-e2e')).toMatchObject({
        'og:title': 'Watch order E2E',
        'og:description': 'By playlist-e2e, 3 anime.',
        'og:url': `${baseURL}/playlist/watch-order-e2e`,
    });
    expect((await share('/user/visibility-e2e/list'))['og:title']).toBe("Visibility E2E's anime list, 1 title");

    const picture = await request.get('/share/anitrack-3.jpg');
    expect(picture.headers()['content-type']).toBe('image/jpeg');
    expect((await picture.body()).length).toBeLessThan(300_000);
});

// Cards 8020 and 8607: the front page says in words what AniTrack is, without any JavaScript.
test('the front page tells visitors what an anime tracker is', async ({ request }) => {
    const html = await (await request.get('/')).text();
    expect(html).toMatch(/<title[^>]*>Free Anime Tracker — AniTrack</);
    expect(html).toMatch(/<meta name="description" content="AniTrack is a free anime tracker\./);

    for (const once of [/<title/g, /<meta name="description"/g, /<link rel="canonical"/g, /<h1/g]) {
        expect(html.match(once), String(once)).toHaveLength(1);
    }
    expect(html).toMatch(/<link rel="canonical" href="https?:\/\/[^/"]+\/?"/);
    expect((await request.get('/welcome', { maxRedirects: 0 })).status()).toBe(301);

    const [anime, intro] = appHtml(html).split('data-test="front-page-text"') as [string, string];
    expect(anime).toMatch(/href="[^"]*\/anime\/[\w-]+"/);
    expect(intro).toContain('Track every anime you watch, all in one place</h2>');
    expect(intro).toContain('What is an anime tracker?</h2>');
    for (const path of ['/schedule', '/seasonal', '/top', '/import', '/alternatives', '/register']) {
        expect(intro, path).toMatch(new RegExp(`href="[^"]*${path}"`));
    }
    for (const question of ['Is AniTrack free?', 'Who can see my list?', 'Does it work on my phone?']) {
        expect(intro).toContain(question);
    }
    // It reads normally: the term isn't repeated to fill space.
    expect(intro.match(/anime tracker/gi)!.length).toBeLessThanOrEqual(3);
});

// Card 6722: one mark everywhere, and no icon file that is empty or missing.
test('every icon the pages and the manifest name is a real picture', async ({ request }) => {
    const html = await (await request.get('/')).text();
    const links = [...html.matchAll(/<link rel="(?:icon|apple-touch-icon)"[^>]*href="([^"]+)"/g)].map((m) => m[1]!);
    expect(links).toEqual(['/favicon.ico', '/icons/shiori-192.png', '/icons/shiori-180.png']);
    expect(html).toContain('<meta name="theme-color" content="#030712">');
    expect(appHtml(html).match(/src="\/icons\/shiori-96\.webp"/g)).toHaveLength(1);
    expect(appHtml(await (await request.get('/anime')).text())).toContain('src="/icons/shiori-96.webp"');

    const manifest = await (await request.get(html.match(/<link rel="manifest" href="([^"]+)"/)![1]!)).json();
    for (const path of [...links, '/icons/shiori-96.webp', ...manifest.icons.map((icon: { src: string }) => icon.src)]) {
        const icon = await request.get(path);
        expect(icon.status(), path).toBe(200);
        expect((await icon.body()).length, path).toBeGreaterThan(1000);
    }
});

// Card 5704: the trailer facade is in the server HTML (no player iframe), and the
// page hydrates onto it without a mismatch.
test('an anime page with a trailer arrives with the play button, not the player', async ({ page, request }) => {
    const html = appHtml(await (await request.get('/anime/trailer-e2e-show')).text());
    expect(html).toContain('data-ui="trailer-play"');
    expect(html).toContain('aria-label="Play the Trailer E2E Show trailer"');
    expect(html).toContain('src="https://i.ytimg.com/vi/e2eTrailer1/hqdefault.jpg"');
    expect(html).not.toContain('<iframe');
    expect(html).not.toContain('youtube-nocookie');

    await page.route('https://i.ytimg.com/**', (route) => route.fulfill({ status: 404, body: '' }));
    const errors = collectErrors(page);
    await page.goto('/anime/trailer-e2e-show');
    await expect(page.getByRole('button', { name: 'Play the Trailer E2E Show trailer' })).toBeVisible();
    expect(errors.filter((e) => !e.includes('404'))).toEqual([]);
});

// Card 6282: a public list's Share link used window on the server, so /list lost
// its server HTML for exactly the users who had one. The status tab comes from the
// query string on both sides, so ?status= hydrates cleanly too.
test('your own public list arrives rendered and hydrates without errors', async ({ page, context, baseURL }) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.goto('/login');
    await page.locator('#email').fill('shelf-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);

    const errors = collectErrors(page);
    for (const { path, shown, hidden } of [
        { path: '/list', shown: 'Shelf E2E 125', hidden: 'Shelf E2E 001' },
        { path: '/list?status=watching', shown: 'Shelf E2E 001', hidden: 'Shelf E2E 125' },
        // Card 6676: every filter is in the address, so the server draws the same titles.
        { path: '/list?genres=Sports&q=shelf&sort=title&view=table', shown: 'Shelf E2E 016', hidden: 'Shelf E2E 015' },
        { path: '/list?show=240&view=compact', shown: 'Shelf E2E 001', hidden: 'Shelf E2E 126' },
    ]) {
        const html = appHtml(await (await page.request.get(path)).text());
        expect(html).toContain('Your collection');
        expect(html).toMatch(/<\/svg>\s*Share\s*(<!--\]-->)?\s*<\/span>\s*<\/button>/);
        expect(html).toContain(shown);
        expect(html).not.toContain(hidden);

        await page.goto(path);
        await expect(page.getByRole('link', { name: shown }).first()).toBeVisible();
        await expect(page.getByRole('link', { name: hidden })).toHaveCount(0);
    }

    await page.getByRole('button', { name: 'Share' }).click();
    await expect(page.getByRole('button', { name: 'Copied!' })).toBeVisible();
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(`${baseURL}/user/shelf-e2e/list`);
    expect(errors).toEqual([]);
});

// Card 6406: what the server writes and what the browser first draws have to agree for every
// visitor. Here: German number formats, a time zone where the date differs, and a phone whose
// clock is wrong. Vue logs "Hydration completed but contains mismatches" as an error if not.
test.describe('for a visitor far from the server', () => {
    test.use({ locale: 'de-DE', timezoneId: 'Pacific/Honolulu' });

    for (const path of [
        '/', '/anime', '/anime/airing-e2e-show', '/seasonal', '/top', '/top/popular', '/schedule', '/schedule?week=1',
        '/people', '/people/voice-e2e', '/studios', '/studios/kumo-studio', '/user/far-e2e', '/user/far-e2e/list',
        '/user/far-e2e/list?view=table',
    ]) {
        test(`${path} hydrates without a mismatch`, async ({ page }) => {
            const errors = collectErrors(page);
            await page.addInitScript(() => {
                const real = Date.now.bind(Date);
                Date.now = () => real() - 47 * 60_000;
            });
            expect((await page.goto(path))!.status()).toBe(200);
            await page.waitForFunction(() => performance.getEntriesByName('anitrack:ready').length > 0);
            expect(errors).toEqual([]);
        });
    }
});

test('numbers and dates read the same for a visitor in another country', async ({ browser, baseURL }) => {
    const context = await browser.newContext({ baseURL, locale: 'de-DE', timezoneId: 'Pacific/Honolulu' });
    const page = await context.newPage();
    await page.goto('/user/far-e2e');
    await page.waitForFunction(() => performance.getEntriesByName('anitrack:ready').length > 0);
    await expect(page.getByText('1,234', { exact: true })).toBeVisible();
    await expect(page.getByText('January 2, 2026')).toBeVisible();
    await page.goto('/people/voice-e2e');
    await expect(page.getByText('May 1, 1990', { exact: true })).toBeVisible();
    await context.close();
});

// Card 6516: the server can't know the visitor's format or time zone, so /settings starts with
// UTC on both sides and switches once the page has loaded.
test('the dates on /settings agree with the server first, then follow the visitor', async ({ browser, baseURL }) => {
    const context = await browser.newContext({ baseURL, locale: 'de-DE', timezoneId: 'Pacific/Honolulu' });
    const page = await context.newPage();
    await page.goto('/login');
    await page.locator('#email').fill('far-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);

    const html = appHtml(await (await page.request.get('/settings')).text());
    expect(html).toContain('Far E2E token');
    expect(html).toContain('Created 2026-01-02 03:00 UTC');
    expect(html).toContain('Last used: 2026-01-03 04:30 UTC');
    expect(html).toContain('Added 2026-01-02 03:00 UTC');

    const errors = collectErrors(page);
    await page.goto('/settings');
    await expect(page.getByText('Created 1.1.2026, 17:00:00')).toBeVisible();
    await expect(page.getByText('Last used: 2.1.2026, 18:30:00')).toBeVisible();
    await expect(page.getByText('Added 1.1.2026, 17:00:00')).toBeVisible();
    expect(errors).toEqual([]);
    await context.close();
});

test('the server HTML has the right countdowns, and the route list once', async ({ page, request }) => {
    const html = await (await request.get('/anime/airing-e2e-show')).text();
    expect(appHtml(html)).toMatch(/1h (3\d|40)m/);
    expect(html.match(/"anime\.show"/g)).toHaveLength(1);
    expect(html).not.toContain('"ziggy":');

    // The visitor's own clock and time zone take over right after.
    await page.goto('/anime/airing-e2e-show');
    await expect(page.getByText(/^1h (3\d|40)m$/)).toBeVisible();
});

// Card 6509: on slow 3G the covers in the server HTML held our code back by up to a second.
test.describe('the cover on the first screen', () => {
    const COVER = '/icons/shiori-192.png?cover';

    /** When the cover's download started, compared with when the page could be used. */
    async function coverTiming(page: Page) {
        await page.goto('/anime/airing-e2e-show');
        const cover = page.getByRole('img', { name: 'Airing E2E Show' }).first();
        await expect.poll(() => cover.evaluate((img: HTMLImageElement) => img.complete && img.currentSrc)).toContain(COVER);
        return page.evaluate((path) => ({
            started: performance.getEntriesByType('resource').find((entry) => entry.name.endsWith(path))!.startTime,
            ready: performance.getEntriesByName('anitrack:ready')[0].startTime,
        }), COVER);
    }

    test('a phone downloads it once the page can be used', async ({ browser, baseURL }) => {
        const context = await browser.newContext({ ...devices['Pixel 7'], baseURL });
        const page = await context.newPage();
        const errors = collectErrors(page);
        const { started, ready } = await coverTiming(page);
        expect(started).toBeGreaterThanOrEqual(ready);
        expect(errors).toEqual([]);
        await context.close();
    });

    test('a wide screen downloads it straight from the server HTML', async ({ page }) => {
        const { started, ready } = await coverTiming(page);
        expect(started).toBeLessThan(ready);
    });

    test('a phone without JavaScript still shows it', async ({ browser, baseURL }) => {
        const context = await browser.newContext({ ...devices['Pixel 7'], baseURL, javaScriptEnabled: false });
        const page = await context.newPage();
        await page.goto('/anime/airing-e2e-show');
        const cover = page.locator(`noscript img[src="${COVER}"]`);
        await expect(cover).toBeVisible();
        expect((await cover.boundingBox())!.width).toBeGreaterThan(100);
        await context.close();
    });
});

// Card 6510: the CSS comes inside the HTML, so a first visit shows without waiting for a
// file; after that the browser has the file and the page only links to it.
test('the CSS is in the HTML once, then comes from the browser cache', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/top');
    await expect(page.locator('head style[data-file]')).toHaveCount(1);
    await expect(page.locator('body')).toHaveCSS('background-color', /^(?!rgba\(0, 0, 0, 0\)).+/);
    const startedAt = () => page.evaluate(() => ({
        css: performance.getEntriesByType('resource').find((entry) => /\/app-[^/]+\.css$/.test(entry.name))?.startTime,
        ready: performance.getEntriesByName('anitrack:ready')[0].startTime,
    }));
    await expect.poll(async () => (await page.context().cookies()).find((cookie) => cookie.name === 'styles')?.value)
        .toMatch(/^app-.+\.css$/);
    const { css, ready } = await startedAt();
    expect(css, 'the file waits until the page can be used').toBeGreaterThanOrEqual(ready);

    await page.goto('/anime');
    await expect(page.locator('head style[data-file]')).toHaveCount(0);
    await expect(page.locator('head link[rel="stylesheet"][href*="/build/assets/app-"]')).toHaveCount(1);
    await expect(page.getByPlaceholder('Search by title...').first()).toBeVisible();
    expect(errors).toEqual([]);
});

// Card 6707: the saved view and the filters in the address are drawn right after a reload.
test('Browse shows the saved view and the filters of a direct link', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/anime');
    await page.getByRole('button', { name: 'List view' }).click();
    await expect(page.getByRole('button', { name: 'Clear Filters' })).toHaveCount(0);

    await page.goto('/anime?filter[format]=TV&sort=-average_score');
    await expect(page.getByRole('button', { name: 'List view' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('main .grid-cols-2')).toHaveCount(0);
    const format = page.getByRole('combobox', { name: 'Format' });
    await expect(format).toHaveText('TV');
    await expect(format).toHaveCSS('color', 'rgb(255, 255, 255)');
    await expect(page.getByRole('combobox', { name: 'Sort by' })).toHaveText('Score');
    await expect(page.getByRole('button', { name: 'Clear Filters' })).toBeVisible();

    await page.getByRole('button', { name: 'Grid view' }).click();
    await expect(page.locator('main .grid-cols-2').first()).toBeVisible();
    expect(errors).toEqual([]);
});
