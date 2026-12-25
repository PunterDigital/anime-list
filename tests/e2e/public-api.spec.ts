import { expect, test } from '@playwright/test';

// Card 7045: an app outside the site signs in with a token and looks things up in the
// catalogue. The `request` fixture sends what such an app sends: no cookies, no Origin.
test('an outside app gets a token and reads the catalogue', async ({ request, page }) => {
    const signIn = await request.post('/api/v1/auth/token', {
        data: { email: 'browse-e2e@example.com', password: 'password', device_name: 'E2E app' },
    });
    expect(signIn.status()).toBe(201);
    const headers = { Authorization: `Bearer ${(await signIn.json()).token}`, Accept: 'application/json' };
    const get = async (path: string) => {
        const answer = await request.get(`/api/v1${path}`, { headers });
        expect(answer.status(), path).toBe(200);
        return answer.json();
    };

    const genre = await get('/anime?filter[genre]=Kumo%20Genre');
    expect(genre.data.map((anime: { slug: string }) => anime.slug)).toEqual(['kumo-e2e-show']);
    expect(genre.meta.current_page).toBe(1);

    for (const path of ['/season', '/schedule', '/top/rated', '/top/popular']) {
        expect(Array.isArray((await get(path)).data), path).toBe(true);
    }

    const [studio] = (await get('/studios?search=kumo')).data;
    expect((await get(`/studios/${studio.slug}`)).anime.data[0].slug).toBe('kumo-e2e-show');

    const [person] = (await get('/people')).data;
    expect((await get(`/people/${person.slug}`)).roles.data[0].anime.slug).toBe('kumo-e2e-show');

    expect((await get('/anime/rated-e2e-show')).anitrack_rating).toEqual({ average: 8.4, count: 10 });

    // The docs name the same addresses.
    await page.goto('/developers#seasons-and-charts');
    for (const title of ['Browse the catalogue', 'Get a season', 'Get the airing schedule', 'Find a studio', 'Find a voice actor']) {
        await expect(page.getByRole('heading', { name: title })).toBeVisible();
    }
});
