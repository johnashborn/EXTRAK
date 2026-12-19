// The scanner on the phone page (resources/js/scanner). Run with: npm test

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { blurOf } from '../../resources/js/scanner/page-blur.js';
import { clean } from '../../resources/js/scanner/page-clean.js';
import { findPage } from '../../resources/js/scanner/page-finder.js';
import { flatten, turn } from '../../resources/js/scanner/page-shape.js';
import { average, blurred, grain, paint, photoOf, seenFrom, writing } from './pictures.js';

const PAPER = [236, 232, 224];
const INK = [40, 38, 42];
const wood = (x, y) => (Math.sin(y / 9 + x / 70) > 0.3 ? [128, 92, 60] : [140, 104, 70]);
const report = (u, v) => (writing(u, v) ? INK : PAPER);

/** How far the corners that were found are from the real ones, at worst, as a share of the photo's long edge. */
function worstMiss(found, real, { width, height }) {
    return Math.max(...found.map(([x, y], k) => Math.hypot(x * (width - 1) - real[k][0], y * (height - 1) - real[k][1]))) / Math.max(width, height);
}

test('finds the sheet on a table, also when the phone is tilted and turned', () => {
    for (const pose of [{}, { lean: 0.5 }, { side: -0.4, spin: 0.2 }, { lean: -0.35, side: 0.3, spin: -0.35 }]) {
        const real = seenFrom(pose);
        const photo = photoOf(real, { sheet: report, table: wood });
        const { corners, found } = findPage(photo);

        assert.ok(found, JSON.stringify(pose));
        assert.ok(worstMiss(corners, real, photo) < 0.006, `${JSON.stringify(pose)}: ${worstMiss(corners, real, photo)}`);
    }
});

test('finds the edge of the paper, not the frame printed on it', () => {
    const real = seenFrom({ lean: 0.2, spin: 0.05, ratio: 297 / 210, away: 1.6 });
    const certificate = (u, v) => {
        const margin = Math.min(u * 297, (1 - u) * 297, v * 210, (1 - v) * 210); // millimetres

        return margin > 10 && margin < 16 ? [28, 60, 110] : PAPER;
    };
    for (const table of [[212, 210, 206], [218, 216, 210]]) { // white tables
        const photo = photoOf(real, { sheet: certificate, table: () => table });

        assert.ok(worstMiss(findPage(photo).corners, real, photo) < 0.01, `${table}`);
    }
});

test('asks for the corners when no sheet can be seen, or only just', () => {
    const faint = photoOf(seenFrom({}), { sheet: report, table: () => PAPER.map((v) => v - 8) });

    assert.equal(findPage(paint(900, 1200, wood)).found, false);
    assert.equal(findPage(faint).found, false);
});

test('gives the page the shape of the real sheet, whatever the tilt', () => {
    for (const pose of [{ lean: 0.5 }, { lean: -0.45, side: 0.25 }, { side: 0.5, spin: 0.1 }]) {
        const real = seenFrom(pose);
        const { width, height } = flatten(photoOf(real, { sheet: report, table: wood }), real.map(([x, y]) => [x / 899, y / 1199]), 2400);

        assert.ok(Math.abs(width / height / (210 / 297) - 1) < 0.02, `${JSON.stringify(pose)}: ${width} x ${height}`);
    }
});

test('keeps a page within the size asked for, and never makes up detail', () => {
    const photo = paint(900, 1200, () => PAPER);
    const whole = [[0, 0], [1, 0], [1, 1], [0, 1]];

    assert.equal(Math.max(flatten(photo, whole, 600).width, flatten(photo, whole, 600).height), 600);
    assert.ok(Math.abs(flatten(photo, whole, 2400).height - 1199) <= 1);
});

test('puts the writing where it belongs on the flat page', () => {
    const real = seenFrom({ lean: 0.4, spin: 0.2 });
    const photo = photoOf(real, { sheet: (u, v) => (u > 0.7 && v < 0.2 ? [200, 30, 30] : PAPER), table: wood });
    const page = flatten(photo, real.map(([x, y]) => [x / 899, y / 1199]), 2400);
    const at = (u, v) => average(page, Math.round(u * page.width), Math.round(v * page.height), 4, 4);

    assert.ok(at(0.85, 0.1)[1] < 60);
    assert.ok(at(0.65, 0.1)[1] > 200);
    assert.ok(at(0.85, 0.25)[1] > 200);
});

test('turns a page in quarters, clockwise', () => {
    const page = paint(6, 4, (x, y) => (x === 0 && y === 0 ? [250, 0, 0] : [0, 0, 0]));
    const turned = turn(page, 1);

    assert.deepEqual([turned.width, turned.height], [4, 6]);
    assert.ok(turned.data[3 * 4] > 200); // the top left corner is now at the top right
    assert.deepEqual(turn(page, 4).data, page.data);
});

test('makes unevenly lit paper white and leaves the writing dark', () => {
    const [w, h] = [780, 1100];
    const page = paint(w, h, (x, y) => {
        const lamp = 0.45 + 0.5 * (x / w) - (Math.hypot(x - 250, y - 700) < 260 ? 0.12 : 0); // a lamp on the right, the phone's shadow
        const [r, g, b] = report(x / w, y / h);

        return [r * lamp, g * lamp * 0.95, b * lamp * 0.8];
    });
    const out = clean(page);
    const [bare, inked] = [[], []];
    for (let y = 120; y < h - 180; y += 3) {
        for (let x = 100; x < w - 100; x += 3) {
            const near = (far) => [[-far, 0], [far, 0], [0, -far], [0, far], [0, 0]].map(([dx, dy]) => writing((x + dx) / w, (y + dy) / h));
            if (near(4).every((ink) => !ink)) bare.push(Math.min(...average(out, x, y, 1, 1)));
            if (near(2).every(Boolean)) inked.push(Math.max(...average(out, x, y, 1, 1)));
        }
    }

    assert.ok(bare.length > 500 && inked.length > 500);
    assert.ok(bare.filter((v) => v === 255).length > 0.98 * bare.length);
    assert.ok(inked.filter((v) => v < 90).length > 0.98 * inked.length);
});

test('keeps coloured ink, shaded boxes and pictures', () => {
    const [w, h] = [780, 1100];
    const page = paint(w, h, (x, y) => {
        if (x > 100 && x < 400 && y > 100 && y < 108) return [40, 60, 160]; // a blue pen
        if (x > 100 && x < 680 && y > 200 && y < 300) return [208, 206, 200]; // a shaded row of a table
        if (x > 100 && x < 400 && y > 450 && y < 700) return [90 + (y - 450) / 4, 130, 70]; // a photo
        return report(x / w, y / h);
    });
    const out = clean(page);
    const looks = (found, colour) => found.forEach((v, k) => {
        const real = (colour[k] / PAPER[k]) * 255; // as it would be on white paper

        assert.ok(Math.abs(v - real) < 15, `${found} for ${colour}`);
    });

    looks(average(out, 150, 103, 200, 2), [40, 60, 160]);
    looks(average(out, 200, 230, 300, 40), [208, 206, 200]);
    looks(average(out, 180, 500, 140, 140), [120, 130, 70]);
});

test('leaves a picture that fills the page as it is', () => {
    const leaves = paint(780, 1100, (x, y) => [60, 130 + 90 * grain(x >> 1, y >> 1), 40]);

    assert.ok(clean(leaves) === leaves);
});

test('tells a blurry page from a sharp one, also when the phone only moved sideways', () => {
    const sharp = paint(780, 1100, (x, y) => report(x / 780, y / 1100));
    const [a, b, c, d] = [sharp, blurred(sharp, 1), blurred(sharp, 2), blurred(sharp, 2, 0)].map(blurOf);

    assert.ok(a < b && b < c, `${a} ${b} ${c}`);
    assert.ok(d > b, `${d} ${b}`);
    assert.equal(blurOf(paint(780, 1100, () => PAPER)), null); // nothing written on it
});

test('copes with pictures of only a few pixels', () => {
    for (const [w, h] of [[1, 1], [3, 40], [20, 20]]) {
        const photo = paint(w, h, () => PAPER);
        const page = flatten(photo, findPage(photo).corners, 2400);

        assert.ok(page.width >= 16 && page.height >= 16);
        assert.equal(clean(page).data.length, page.data.length);
        assert.equal(blurOf(page), null);
    }
});
