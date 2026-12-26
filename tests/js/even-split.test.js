// Splitting a target evenly among campuses or departments. Run with: npm test

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { evenSplit } from '../../resources/js/even-split.js';

test('gives everyone the same, the remainder going one each to the first', () => {
    assert.deepEqual(evenSplit(120, 7), [18, 17, 17, 17, 17, 17, 17]);
    assert.deepEqual(evenSplit(0, 3), [0, 0, 0]);
    assert.deepEqual(evenSplit(2, 3), [1, 1, 0]);
});

test('has nothing to give to nobody', () => {
    assert.deepEqual(evenSplit(5, 0), []);
});
