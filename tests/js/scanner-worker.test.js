// The worker that runs the scanner on the phone page: the jobs it gets and what it answers. Run with: npm test

import assert from 'node:assert/strict';
import { before, test } from 'node:test';
import { average, blurred, photoOf, seenFrom, writing } from './pictures.js';

const real = seenFrom({ lean: 0.2, spin: 0.1, away: 0.85 }, 1500, 2000);
const photo = photoOf(real, {
    width: 1500,
    height: 2000,
    sheet: (u, v) => (writing(u, v) ? [40, 38, 42] : [200, 190, 170]),
    table: () => [110, 80, 55],
});
const sheet = { cleaned: true, turns: 0, maxPx: 2400 };

/** Sends a job as scanner.js does; like the browser, a handed over buffer is gone on the sending side. */
async function ask(job, input) {
    return new Promise((resolve) => {
        self.postMessage = (message, handOver) => resolve(structuredClone(message, { transfer: handOver }));
        self.onmessage({ data: { id: 7, job, input } });
    });
}

const open = (image) => ask('open', { image: { ...image, data: image.data.slice() } });

before(async () => {
    globalThis.self = {};
    await import('../../resources/js/scanner/worker.js');
});

test('finds the page and makes a clean scan of it', async () => {
    const { id, answer: { corners, found } } = await open(photo);
    const { answer: { image, small, blurry } } = await ask('scan', { ...sheet, corners });

    assert.equal(id, 7);
    assert.ok(found);
    assert.ok(Math.abs(image.width / image.height / (210 / 297) - 1) < 0.02);
    assert.deepEqual(average(image, 20, 20, 30, 30), [255, 255, 255]);
    assert.deepEqual([small, blurry], [false, false]);
});

test('gives the same scan again after a turn and after a look at the page as photographed', async () => {
    const { answer: { corners } } = await open(photo);
    const first = (await ask('scan', { ...sheet, corners })).answer.image;
    const plain = (await ask('scan', { ...sheet, corners, cleaned: false })).answer.image;
    const turned = (await ask('scan', { ...sheet, corners, turns: 1 })).answer.image;
    const again = (await ask('scan', { ...sheet, corners })).answer.image;

    assert.ok(average(plain, 20, 20, 30, 30)[2] < 200); // the colour of the paper, not white
    assert.deepEqual([turned.width, turned.height], [first.height, first.width]);
    assert.ok(Buffer.from(first.data.buffer).equals(Buffer.from(again.data.buffer)));
});

test('follows the corners that a person sets', async () => {
    const { answer: { corners } } = await open(photo);
    const whole = (await ask('scan', { ...sheet, corners })).answer.image;
    const [a, b] = corners;
    const half = [a, b, [b[0], (b[1] + corners[2][1]) / 2], [a[0], (a[1] + corners[3][1]) / 2]];
    const cut = (await ask('scan', { ...sheet, corners: half })).answer.image;

    assert.ok(cut.width / cut.height > 1.5 * (whole.width / whole.height));
});

test('warns about a page that is small in the photo and about a blurry one', async () => {
    const far = photoOf(seenFrom({}), { sheet: (u, v) => (writing(u, v) ? [40, 38, 42] : [200, 190, 170]), table: () => [110, 80, 55] });
    const scanOf = async (image) => (await ask('scan', { ...sheet, corners: (await open(image)).answer.corners })).answer;

    assert.equal((await scanOf(far)).small, true);
    assert.equal((await scanOf(blurred(photo, 3))).blurry, true);
});

test('answers with the error when a job fails, and goes on with the next photo', async () => {
    await open(photo);
    await ask('close');
    const { error } = await ask('scan', { ...sheet, corners: [[0, 0], [1, 0], [1, 1], [0, 1]] });

    assert.match(error, /TypeError/);
    assert.ok((await open(photo)).answer.found);
});
