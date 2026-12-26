// Whether a form still shows what is saved. Run with: npm test

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { sameValues } from '../../resources/js/form-values.js';

test('treats a number and the text of it as the same', () => {
    assert.equal(sameValues(['120', '70'], [120, ' 70 ']), true);
    assert.equal(sameValues(['17'], ['017']), true);
});

test('treats blank as equal only to blank', () => {
    assert.equal(sameValues(['', ''], [null, undefined]), true);
    assert.equal(sameValues([''], [0]), false);
    assert.equal(sameValues(['0'], ['']), false);
});

test('sees a changed, added or missing value', () => {
    assert.equal(sameValues(['120', '70'], ['120', '71']), false);
    assert.equal(sameValues(['120'], ['120', '']), false);
    assert.equal(sameValues(['120', ''], ['120']), false);
});

test('is the same again when a value is typed back', () => {
    const saved = ['120', '70'];
    assert.equal(sameValues(saved, ['120', '7']), false);
    assert.equal(sameValues(saved, ['120', '70']), true);
});
