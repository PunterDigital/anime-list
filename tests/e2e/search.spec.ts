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
