import assert from 'node:assert/strict';
import { test } from 'node:test';
import { parseScore } from './score.ts';

// Card 6634: the score went out times 10, and the API takes 0-10.
test('a score is sent as it was typed', () => {
    for (let score = 0; score <= 10; score++) {
        assert.equal(parseScore(String(score)), score);
    }
});

test('an empty field clears the score', () => {
    assert.equal(parseScore(''), null);
});

test('anything the API refuses is not sent', () => {
    for (const raw of ['11', '-1', '8.5', '85', 'abc']) {
        assert.equal(parseScore(raw), undefined, raw);
    }
});
