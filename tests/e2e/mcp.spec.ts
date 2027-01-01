import { expect, test } from '@playwright/test';
import { createHash, randomBytes } from 'node:crypto';
import { hits } from './axe';

// Card 7046: what Claude or ChatGPT does, from looking the server up to changing the list, with
// the person's part in the browser. `request` sends no cookies, like such an app.
test('an AI app is connected, uses the list, and is disconnected in Settings', async ({ page, request, baseURL }) => {
    const errors: string[] = [];
    page.on('console', (message) => {
        if (message.type() === 'error') errors.push(message.text());
    });

    const meta = await (await request.get('/.well-known/oauth-authorization-server')).json();
    // Back to a page of our own that is always there; "localhost" stands for an app on a computer.
    const callback = `${baseURL}/up`;
    const register = await request.post(meta.registration_endpoint, {
        data: { client_name: 'E2E Assistant', redirect_uris: [callback] },
    });
    expect(register.status()).toBe(201);
    const { client_id } = await register.json();

    const verifier = randomBytes(32).toString('hex');
    const authorize = `${meta.authorization_endpoint}?${new URLSearchParams({
        client_id,
        redirect_uri: callback,
        response_type: 'code',
        scope: 'mcp:use',
        state: 'e2e-state',
        code_challenge: createHash('sha256').update(verifier).digest('base64url'),
        code_challenge_method: 'S256',
    })}`;

    // Signed out: log in first, then the question.
    await page.goto(authorize);
    await expect(page).toHaveURL(/\/login/);
    await page.getByLabel('Email').fill('mcp-e2e@example.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.locator('form').getByRole('button', { name: 'Login', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Connect E2E Assistant to AniTrack?' })).toBeVisible();
    await expect(page.getByText('mcp-e2e@example.com')).toBeVisible();
    await expect(page.locator('[data-test="connect-host"]')).toContainText('an app on this computer');
    expect(await hits(page, ['button-name', 'color-contrast', 'heading-order', 'label', 'link-name', 'list'])).toEqual([]);

    await page.getByRole('button', { name: 'Cancel' }).click();
    await page.waitForURL(/\/up\?/);
    expect(new URL(page.url()).searchParams.get('error')).toBe('access_denied');

    await page.goto(authorize);
    await page.getByRole('button', { name: 'Connect', exact: true }).click();
    await page.waitForURL(/\/up\?/);
    const back = new URL(page.url()).searchParams;
    expect(back.get('state')).toBe('e2e-state');

    const token = await request.post(meta.token_endpoint, {
        form: { grant_type: 'authorization_code', client_id, redirect_uri: callback, code: back.get('code')!, code_verifier: verifier },
    });
    expect(token.status()).toBe(200);
    const { access_token } = await token.json();
    const call = (method: string, params: object) =>
        request.post('/mcp', {
            headers: { Authorization: `Bearer ${access_token}`, Accept: 'application/json, text/event-stream' },
            data: { jsonrpc: '2.0', id: 1, method, params },
        });
    const tool = async (name: string, args: object) => {
        const { result } = await (await call('tools/call', { name, arguments: args })).json();
        expect(result.isError ?? false, result.content[0].text).toBe(false);
        return JSON.parse(result.content[0].text);
    };

    const hello = await (
        await call('initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'e2e', version: '1' } })
    ).json();
    expect(hello.result.serverInfo.name).toBe('AniTrack');

    const { results } = await tool('search_anime', { query: 'kumo e2e' });
    const saved = await tool('save_to_list', { anime_id: results[0].anime_id, list_status: 'watching', score: 8 });
    expect(saved.saved).toBe('added');
    expect((await tool('read_list', {})).entries.map((entry: { title: string }) => entry.title)).toContain(results[0].title);

    // On the site at once.
    await page.goto('/list');
    await expect(page.getByText(results[0].title).first()).toBeVisible();

    await page.goto('/settings');
    const section = page.locator('[data-test="connected-apps"]');
    await expect(section.locator('[data-test="mcp-url"]')).toHaveText(`${baseURL}/mcp`);
    page.on('dialog', (dialog) => dialog.accept());
    await expect(section.getByText('Can change your list')).toBeVisible();
    await section.getByRole('button', { name: 'Disconnect E2E Assistant' }).click();
    await expect(section.getByText('No apps connected.')).toBeVisible();
    expect((await call('ping', {})).status()).toBe(401);

    // Card 7145: connected again, now read-only.
    await page.goto(authorize);
    await page.getByLabel('Read only').check();
    await page.getByRole('button', { name: 'Connect', exact: true }).click();
    await page.waitForURL(/\/up\?/);
    const again = await request.post(meta.token_endpoint, {
        form: { grant_type: 'authorization_code', client_id, redirect_uri: callback, code: new URL(page.url()).searchParams.get('code')!, code_verifier: verifier },
    });
    const readOnly = await request.post('/mcp', {
        headers: { Authorization: `Bearer ${(await again.json()).access_token}`, Accept: 'application/json, text/event-stream' },
        data: { jsonrpc: '2.0', id: 1, method: 'tools/list', params: {} },
    });
    expect((await readOnly.json()).result.tools.map((t: { name: string }) => t.name)).toEqual(['search_anime', 'read_list']);
    await page.goto('/settings');
    await expect(section.getByText('Read only')).toBeVisible();

    expect(errors).toEqual([]);
});
