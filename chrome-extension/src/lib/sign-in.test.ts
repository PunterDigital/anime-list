import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { challengeFor, codeFrom, connectUrl, randomText } from './sign-in.ts';

// Card 7098.
test('the challenge is the S256 of a verifier that is new every time', async () => {
    const verifier = randomText();
    assert.match(verifier, /^[A-Za-z0-9_-]{43}$/);
    assert.notEqual(verifier, randomText());
    assert.equal(await challengeFor(verifier), createHash('sha256').update(verifier).digest('base64url'));
});

test('the page gets the address to come back to, the challenge and the state', () => {
    const url = new URL(connectUrl('https://anitrack.app', 'https://abc.chromiumapp.org/', 'challenge', 'state'));
    assert.equal(url.origin + url.pathname, 'https://anitrack.app/extension/connect');
    assert.deepEqual(Object.fromEntries(url.searchParams), {
        redirect_uri: 'https://abc.chromiumapp.org/',
        code_challenge: 'challenge',
        state: 'state',
    });
});

test('only the answer to this sign-in counts', () => {
    assert.equal(codeFrom('https://abc.chromiumapp.org/?code=one&state=mine', 'mine'), 'one');
    assert.equal(codeFrom('https://abc.chromiumapp.org/?error=access_denied&state=mine', 'mine'), null);
    assert.throws(() => codeFrom('https://abc.chromiumapp.org/?code=one&state=other', 'mine'));
    assert.throws(() => codeFrom(undefined, 'mine'));
});

test('the ids are the ones that go with the keys', () => {
    const json = (path: string) => JSON.parse(readFileSync(new URL(path, import.meta.url), 'utf8'));
    const keys = json('../../keys.json') as Record<'stable' | 'dev', { id: string; key: string }>;
    for (const { id, key } of Object.values(keys)) {
        const hash = createHash('sha256').update(Buffer.from(key, 'base64')).digest('hex').slice(0, 32);
        assert.equal(id, [...hash].map((c) => String.fromCharCode(97 + parseInt(c, 16))).join(''));
    }
    assert.equal(json('../../public/manifest.json').key, keys.stable.key);
});
