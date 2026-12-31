// Splitting a target evenly among campuses or departments. Run with: npm test

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { canSplit, evenSplit, splitShares } from '../../resources/js/even-split.js';

test('gives everyone the same, the remainder going one each to the first', () => {
    assert.deepEqual(evenSplit(120, 7), [18, 17, 17, 17, 17, 17, 17]);
    assert.deepEqual(evenSplit(0, 3), [0, 0, 0]);
    assert.deepEqual(evenSplit(2, 3), [1, 1, 0]);
});

test('has nothing to give to nobody', () => {
    assert.deepEqual(evenSplit(5, 0), []);
});

test('splits only a whole total above zero among someone', () => {
    assert.equal(canSplit('17', 2), true);
    for (const total of ['', '0', 0, '1.5', '-1', 'abc', null]) assert.equal(canSplit(total, 2), false, String(total));
    assert.equal(canSplit(17, 0), false);
});

test('leaves skipped rows as they are and shares the total among the others', () => {
    assert.deepEqual(splitShares(17, ['', '6', ''], [false, true, false]), [9, '6', 8]);
    assert.deepEqual(splitShares(5, ['1', '2'], []), [3, 2]);
    assert.deepEqual(splitShares(5, ['4'], [true]), ['4']);
});
