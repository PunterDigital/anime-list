import { expect, test, type Page } from '@playwright/test';

// Card 6678. E2ESeeder gives Frieren, Cowboy Bebop and Mob Psycho 100 their MyAnimeList numbers.

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

async function signUp(page: Page) {
    const id = Date.now();
    await page.goto('/register');
    await page.locator('#name').fill('Importer');
    await page.locator('#username').fill(`importer${id}`);
    await page.locator('#email').fill(`importer${id}@example.com`);
    await page.locator('#password').fill('a-long-test-password-1');
    await page.locator('#password_confirmation').fill('a-long-test-password-1');
    await page.getByRole('button', { name: 'Sign Up' }).click();
    await expect(page).not.toHaveURL(/\/register/);
}

const title = (id: number | '', name: string, status: string, episodes: number, score = 0, comments = '') =>
    `<anime><series_animedb_id>${id}</series_animedb_id><series_title><![CDATA[${name}]]></series_title>`
    + `<my_watched_episodes>${episodes}</my_watched_episodes><my_score>${score}</my_score><my_status>${status}</my_status>`
    + `<my_comments><![CDATA[${comments}]]></my_comments></anime>`;

async function choose(page: Page, name: string, content: string | Buffer) {
    await page.locator('input[type="file"]').setInputFiles({ name, mimeType: 'application/octet-stream', buffer: Buffer.from(content) });
}

test('wrong files are explained, the preview says what will happen, and overwriting is a choice', async ({ page }) => {
    const errors = collectErrors(page);
    await signUp(page);
    await page.goto('/import');

    // The file box works from the keyboard.
    await page.locator('input[type="file"]').focus();
    await expect(page.locator('input[type="file"]')).toBeFocused();

    const alert = page.getByRole('alert');
    await choose(page, 'cover.png', Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]));
    await expect(alert).toContainText("This isn't a list file.");
    await choose(page, 'empty.xml', '');
    await expect(alert).toContainText('This file is empty.');
    await choose(page, 'other.xml', '<?xml version="1.0"?><rss/>');
    await expect(alert).toContainText("This XML file isn't a MyAnimeList export.");
    await expect(page.getByText('Import complete')).toHaveCount(0);

    await choose(page, 'first.xml', `<myanimelist>${title(1, 'Cowboy Bebop', 'Completed', 12, 9, 'See you, space cowboy')}</myanimelist>`);
    await expect(alert).toHaveCount(0);
    await page.getByRole('button', { name: 'Import 1 title' }).click();
    await expect(page.getByRole('heading', { name: 'Import complete' })).toBeVisible();

    await page.getByRole('button', { name: 'Import another file' }).click();
    await choose(page, 'second.xml', `<myanimelist>${title(1, 'Cowboy Bebop', 'Watching', 3)}${title(32182, 'Mob Psycho 100', 'Watching', 2)}${title('', 'Lost Show', 'Completed', 1)}</myanimelist>`);
    await expect(page.getByRole('heading', { name: 'Preview: 3 titles in your file' })).toBeVisible();
    await expect(page.getByRole('row', { name: /Cowboy Bebop/ })).toContainText('Already on your list');
    await expect(page.getByRole('row', { name: /Mob Psycho 100/ })).toContainText('New');
    await expect(page.getByRole('row', { name: /Lost Show/ })).toContainText('Not found');
    await page.getByRole('button', { name: 'Already on your list 1' }).click();
    await expect(page.getByRole('row', { name: /Mob Psycho 100/ })).toHaveCount(0);
    await page.getByRole('button', { name: 'Already on your list 1' }).click();

    const overwrite = page.getByLabel('Overwrite 1 title with what is in the file');
    await expect(overwrite).not.toBeChecked();
    await expect(page.getByText('Where the file has no score, date or note, yours is kept.', { exact: false })).toBeVisible();
    await overwrite.check();
    await expect(page.getByRole('button', { name: 'Import 2 titles' })).toBeVisible();
    await overwrite.uncheck();
    await page.getByRole('button', { name: 'Import 1 title' }).click();

    // The skipped and the missing title are named.
    await page.getByText('1 title skipped: already on your list').click();
    await expect(page.getByRole('listitem').filter({ hasText: 'Cowboy Bebop' })).toBeVisible();
    await page.getByText('1 title could not be found').click();
    await expect(page.getByRole('listitem').filter({ hasText: 'Lost Show' })).toBeVisible();

    // Nothing new: said before anything is pressed.
    await page.getByRole('button', { name: 'Import another file' }).click();
    await choose(page, 'third.xml', `<myanimelist>${title(1, 'Cowboy Bebop', 'Watching', 3)}</myanimelist>`);
    await expect(page.getByText('There is nothing new in this file.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Import 0 titles' })).toBeDisabled();
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Import 1 title' }).click();
    await expect(page.getByRole('heading', { name: 'Import complete' })).toBeVisible();

    // Overwritten, but the score and the note stayed. The note is in the export.
    const xml = await (await page.request.get('/list/export')).text();
    const bebop = xml.split('<anime>').find((part) => part.includes('<series_animedb_id>1</series_animedb_id>'))!;
    expect(bebop).toContain('<my_status>Watching</my_status>');
    expect(bebop).toContain('<my_score>9</my_score>');
    expect(bebop).toContain('<my_comments>See you, space cowboy</my_comments>');

    // Refused files answer 422, which Chrome logs.
    expect(errors.filter((e) => !e.includes('422'))).toEqual([]);
});

test('a long import survives failed checks, and coming back finds it', async ({ page }) => {
    const errors = collectErrors(page);
    await signUp(page);

    // The queue runs at once here, so the server's answers are the test's.
    const result = { imported: 300, updated: 0, skipped: 0, errors: 0, total: 300, skipped_titles: [], not_found: [], failed: [] };
    let running: object | null = { token: 't', status: 'processing', processed: 60, total: 300 };
    await page.route('**/import', async (route) => {
        const response = await route.fetch();
        const body = (await response.text()).replace('"running":null', `"running":${JSON.stringify(running)}`);
        await route.fulfill({ response, body });
    });
    const answers = [
        { status: 502, body: 'Bad gateway' },
        { status: 502, body: 'Bad gateway' },
        { status: 200, body: JSON.stringify({ token: 't', status: 'processing', processed: 150, total: 300 }) },
        { status: 200, body: JSON.stringify({ token: 't', status: 'done', processed: 300, total: 300, result }) },
    ];
    await page.route('**/import/status*', (route) => route.fulfill({ contentType: 'application/json', ...(answers.shift() ?? answers[0]!) }));

    await page.goto('/import');
    const bar = page.getByRole('progressbar');
    await expect(bar).toHaveAttribute('aria-valuenow', '20');
    await expect(page.getByText('You can leave this page.', { exact: false })).toBeVisible();

    await expect(page.getByText("We can't reach AniTrack right now.", { exact: false })).toBeVisible({ timeout: 15_000 });
    await expect(bar).toHaveAttribute('aria-valuenow', '50', { timeout: 20_000 });
    await expect(page.getByText("We can't reach AniTrack right now.", { exact: false })).toHaveCount(0);

    // Leave and come back: still there.
    running = { token: 't', status: 'processing', processed: 150, total: 300 };
    await page.goto('/anime');
    await page.goto('/import');
    await expect(bar).toHaveAttribute('aria-valuenow', '50');
    await expect(page.getByRole('heading', { name: 'Import complete' })).toBeVisible({ timeout: 15_000 });

    expect(errors.filter((e) => !e.includes('502'))).toEqual([]);
});
