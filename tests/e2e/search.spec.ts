import { expect, test, type Page } from '@playwright/test';

// Cards 6680, 6681 and 6693: typos, studios and people in the search, filter chips, page links.

function collectErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));
    return errors;
}

test('a typo in the search leads to the title', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/');
    const box = page.getByPlaceholder('Search anime...');
    // The text never says "nothing found" before the search has run.
    await page.evaluate(() => {
        new MutationObserver(() => {
            if (document.body.innerText.includes('No results found')) document.body.dataset.flashed = 'yes';
        }).observe(document.body, { childList: true, subtree: true, characterData: true });
    });
    await box.pressSequentially('cowbyo bebpo', { delay: 60 });
    await expect(page.getByText('Did you mean cowboy bebop?')).toBeVisible();
    expect(await page.evaluate(() => document.body.dataset.flashed)).toBeUndefined();
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/anime\/cowboy-bebop$/);

    await page.goto('/anime?filter[search]=cowbyo');
    await page.getByRole('button', { name: 'Did you mean "cowboy"?' }).click();
    await expect(page.getByRole('link', { name: /Cowboy Bebop/ }).first()).toBeVisible();
    await expect(page.getByPlaceholder('Search by title...')).toHaveValue('cowboy');

    await page.goto('/anime?filter[search]=zzzznothing');
    await page.getByRole('button', { name: 'Clear search' }).click();
    await expect(page).toHaveURL(/\/anime$/);
    expect(errors).toEqual([]);
});

test('the count in the suggestions is what Browse shows', async ({ page }) => {
    await page.goto('/');
    await page.getByPlaceholder('Search anime...').fill('shelf');
    const all = page.getByRole('option', { name: /^View all \d+ results$/ });
    const count = (await all.innerText()).match(/\d+/)![0];
    expect(Number(count)).toBeGreaterThan(20);
    await all.click();
    await expect(page.getByRole('status').filter({ hasText: `${count} results` })).toBeVisible();
});

test('the search leads to studios and people, and the footer has their pages', async ({ page }) => {
    await page.goto('/');
    const box = page.getByPlaceholder('Search anime...');
    await box.fill('kumo studio');
    await page.getByRole('group', { name: 'Studios' }).getByRole('option', { name: 'Kumo Studio' }).click();
    await expect(page).toHaveURL(/\/studios\/kumo-studio$/);

    await page.goto('/');
    await box.fill('e2e voice');
    await page.getByRole('group', { name: 'People' }).getByRole('option').first().click();
    await expect(page).toHaveURL(/\/people\//);

    for (const name of ['Studios', 'Producers', 'Voice Actors']) {
        await page.locator('footer').getByRole('link', { name }).click();
        await expect(page.getByRole('heading', { level: 1 })).toContainText(name);
    }
});

test('page numbers are links that keep the filters, and Back works', async ({ page }) => {
    await page.goto('/anime?sort=title_romaji');
    const pages = page.getByRole('navigation', { name: 'Pages' });
    await expect(pages.getByRole('link', { name: 'Page 1', exact: true })).toHaveAttribute('aria-current', 'page');
    const second = pages.getByRole('link', { name: 'Page 2', exact: true });
    await expect(second).toHaveAttribute('href', '/anime?sort=title_romaji&page=2');
    await second.click();
    await expect(page).toHaveURL(/[?&]page=2(&|$)/);
    await expect(page).toHaveURL(/[?&]sort=title_romaji(&|$)/);
    await expect(page).toHaveTitle(/Page 2/);
    await expect(second).toHaveAttribute('aria-current', 'page');
    expect(await page.evaluate(() => scrollY)).toBe(0);
    await expect(page.locator('link[rel=canonical]')).toHaveAttribute('href', /\/anime\?page=2$/);
    await pages.getByRole('link', { name: 'Prev' }).click();
    await expect(page).toHaveURL(/\/anime\?sort=title_romaji$/);
    await page.goBack();
    await expect(second).toHaveAttribute('aria-current', 'page');

    await page.goto('/anime?sort=title_romaji&page=99999');
    await expect(page).toHaveURL(/[?&]page=\d{1,2}(&|$)/);
    await expect(pages.getByRole('link', { name: 'Next' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: /E2E/ }).first()).toBeVisible();
});

test.describe('on a phone', () => {
    test.use({ viewport: { width: 390, height: 844 } });

    test('the filters that are on are shown, and each can be taken off', async ({ page }) => {
        await page.goto('/anime?filter[format]=TV&filter[status]=FINISHED');
        const toggle = page.getByRole('button', { name: /^Filters/ });
        await expect(toggle).toHaveText('Filters (2)');
        await page.getByRole('button', { name: 'Remove filter TV' }).click();
        await expect(page).toHaveURL(/\?filter(\[|%5B)status(\]|%5D)=FINISHED$/);
        await expect(toggle).toHaveText('Filters (1)');
        await page.getByRole('button', { name: 'Remove filter Finished' }).click();
        await expect(toggle).toHaveText('Filters');
        await expect(page.getByRole('status').filter({ hasText: /\d results/ })).toBeVisible();

        await page.getByRole('combobox', { name: 'Sort by' }).click();
        await page.getByRole('option', { name: 'Upcoming' }).click();
        await expect(page).toHaveURL(/sort=upcoming$/);
        await page.goto('/anime?filter[studio]=' + (await studioId(page)));
        await expect(page.getByRole('button', { name: 'Remove filter Kumo Studio' })).toBeVisible();
    });
});

async function studioId(page: Page): Promise<number> {
    const { studios } = await (await page.request.get('/api/anime/filters')).json();
    return studios.find((studio: { name: string }) => studio.name === 'Kumo Studio').id;
}

// Card 6682, behind the multi-filters flag: browse-e2e has it, guests don't.
test('several genres and formats and a range of years can be picked and taken off', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/login');
    await page.locator('#email').fill('browse-e2e@example.com');
    await page.locator('#password').fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    const query = () => decodeURIComponent(new URL(page.url()).search);

    // An old link still works; its year becomes a range of one year.
    await page.goto('/anime?filter[genre]=Kumo Genre&filter[season_year]=2020');
    const genres = page.getByRole('group', { name: 'Genre (all of these)' });
    await expect(genres.getByRole('button', { name: 'Kumo Genre' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByRole('combobox', { name: 'From year' })).toHaveText('2020');
    await expect(page.getByRole('combobox', { name: 'To year' })).toHaveText('2020');

    // With the keyboard.
    await page.goto('/anime');
    const formats = page.getByRole('group', { name: 'Format (any of these)' });
    await formats.getByRole('button', { name: 'TV', exact: true }).focus();
    await page.keyboard.press('Space');
    await expect.poll(query).toBe('?filter[format]=TV');
    await formats.getByRole('button', { name: 'Movie' }).focus();
    await page.keyboard.press('Enter');
    await expect.poll(query).toBe('?filter[format]=TV,MOVIE');
    await expect(formats.getByRole('button', { name: 'Movie' })).toBeFocused();

    // From after To is turned round.
    for (const [label, year] of [['To year', '2001'], ['From year', '2024']]) {
        await page.getByRole('combobox', { name: label }).focus();
        await page.keyboard.type(year!.slice(0, 1));
        await expect(page.getByRole('searchbox', { name: 'Filter options' })).toBeFocused();
        await page.keyboard.type(year!.slice(1));
        await page.keyboard.press('Enter');
    }
    await expect.poll(query).toBe('?filter[format]=TV,MOVIE&filter[year_from]=2001&filter[year_to]=2024');

    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.getByRole('button', { name: 'Filters (3)' })).toBeVisible();
    await page.getByRole('button', { name: 'Remove filter 2001 to 2024' }).click();
    await page.getByRole('button', { name: 'Remove filter TV' }).click();
    await expect.poll(query).toBe('?filter[format]=MOVIE');
    await page.reload();
    await expect(page.getByRole('button', { name: 'Remove filter Movie' })).toBeVisible();
    await page.getByRole('button', { name: 'Filters (1)' }).click();
    await expect(formats.last().getByRole('button', { name: 'Movie' })).toHaveAttribute('aria-pressed', 'true');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);
    expect(errors).toEqual([]);
});
