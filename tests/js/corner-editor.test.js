// The dots on the corners screen of the phone page. Run with: npm test

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { cornerEditor } from '../../resources/js/scanner/corner-editor.js';

const editor = (corners) => ({ ...cornerEditor(), corners, magnify() {} });
const page = () => [[0.1, 0.1], [0.9, 0.15], [0.85, 0.9], [0.15, 0.85]];

test('accepts the corners of a page and refuses what no page can be', () => {
    const moved = (k, to) => page().map((corner, i) => (i === k ? to : corner));

    assert.equal(editor(page()).crossed(), false);
    assert.equal(editor([[0, 0], [1, 0], [1, 1], [0, 1]]).crossed(), false);
    assert.equal(editor(moved(0, [0.95, 0.95])).crossed(), true); // two sides cross
    assert.equal(editor(moved(2, [0.3, 0.3])).crossed(), true); // dented
    assert.equal(editor(moved(1, [0.12, 0.45])).crossed(), true); // three corners in one line
    assert.equal(editor(page().map(() => [0.5, 0.5])).crossed(), true);
});

test('moves a corner with the arrow keys, more with Shift, and never off the photo', () => {
    const dots = editor(page());
    const press = (k, key, shiftKey = false) => {
        let stopped = false;
        dots.nudge(k, { key, shiftKey, preventDefault: () => { stopped = true; } });

        return stopped;
    };

    assert.equal(press(0, 'ArrowRight'), true); // the screen must not scroll as well
    assert.deepEqual(dots.corners[0].map((v) => v.toFixed(3)), ['0.102', '0.100']);
    press(0, 'ArrowUp', true);
    assert.equal(dots.corners[0][1].toFixed(3), '0.080');
    for (let n = 0; n < 9; n += 1) press(1, 'ArrowRight', true);
    assert.equal(dots.corners[1][0], 1);
    assert.equal(press(0, 'Tab'), false);
});
