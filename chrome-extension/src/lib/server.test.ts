import assert from 'node:assert/strict';
import { test } from 'node:test';
import { allowedServer } from './server.ts';

test('a release build only talks to anitrack.app', () => {
    assert.equal(allowedServer('https://anitrack.app', false), 'https://anitrack.app');
    for (const address of ['http://anitrack.app', 'https://example.com', 'http://localhost:8000', '']) {
        assert.equal(allowedServer(address, false), null, address);
    }
});

test('a development build takes https, and http on your own machine', () => {
    assert.equal(allowedServer('https://staging.example.com/some/path', true), 'https://staging.example.com');
    assert.equal(allowedServer('http://localhost:8000/', true), 'http://localhost:8000');
    assert.equal(allowedServer('http://127.0.0.1:8124', true), 'http://127.0.0.1:8124');
    for (const address of ['http://anitrack.app', 'http://localhost.example.com', 'http://localhost@example.com', 'https://me:secret@example.com', 'ftp://localhost', 'javascript:1', 'anitrack.app', '']) {
        assert.equal(allowedServer(address, true), null, address);
    }
});
