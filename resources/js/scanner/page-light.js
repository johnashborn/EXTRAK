// How much light falls on the paper, everywhere on a flat page. A photo of a page is never evenly lit: there is the lamp
// on one side and the shadow of the phone. An image is {data: RGBA bytes, width, height}.

import { grow, shrink } from './planes.js';

const BLOCKS = 110; // along the long edge, for telling paper from pictures
const CELLS = 300; // along the long edge, for the edges of shadows
const THICKEST = 4; // cells: writing and lines up to about twice this thick (three blocks) are told from shadows

/**
 * The colour that bare paper has in every cell of the page (r, g, b), how much the cell looks like a picture or printed
 * shading (`picture`, 0 to 1), and how coarse the grain of the paper is. Null when little of the page is paper.
 *
 * Blocks of the page are trusted to be paper outward from the lightest ones, for as long as the paper hardly changes. A
 * darker region beside them is paper in a shadow, unless it is a box: that is printed shading. A picture starts with a
 * bigger step. Shading and pictures take the light of the paper around them, so they keep their colour.
 *
 * @param light the lightness of every pixel
 * @param soft the same, softened, so that the grain of the paper does not count
 */
export function paperLight(image, light, soft) {
    const blocks = measureBlocks(image, light);
    const { cols, rows, tone, planes, spread } = blocks;
    const { bare, shaded } = sortBlocks(blocks);
    if (bare.length < 0.15 * tone.length) return null;

    const trusted = new Uint8Array(tone.length);
    bare.forEach((c) => { trusted[c] = 1; });
    const [r, g, b] = planes.map((plane) => smooth(smooth(fill(plane, trusted, cols, rows), cols, rows), cols, rows));
    const picture = tone.map((v, c) => {
        if (trusted[c]) return 0;
        if (shaded[c]) return 1;
        let edgeOfShadow = false; // paper just as dark right beside it
        around(c, cols, rows, (t) => { edgeOfShadow ||= trusted[t] === 1 && tone[t] < 1.05 * v; });

        // Nothing in it as light as the paper around: part of a picture or a dark box.
        return edgeOfShadow ? 0 : Math.min(1, Math.max(0, (0.93 - v / (0.299 * r[c] + 0.587 * g[c] + 0.114 * b[c])) / 0.12));
    });
    const grains = bare.map((c) => spread[c]).sort((p, q) => p - q);

    return {
        ...followShadows({ ...blocks, r, g, b, picture: smooth(grow(atLeastTwoWide(picture, cols, rows), cols, rows, 1), cols, rows) }, image, soft),
        grain: grains[Math.floor(grains.length / 4)] / 0.84,
    };
}

/** For every block: how light its light parts are (`tone`), their colour, and how far its middle pixel is below them. */
function measureBlocks({ data, width, height }, light) {
    const size = Math.max(6, Math.round(Math.max(width, height) / BLOCKS));
    const cols = Math.ceil(width / size);
    const rows = Math.ceil(height / size);
    const n = cols * rows;
    const planes = [new Float32Array(n), new Float32Array(n), new Float32Array(n)];
    const tone = new Float32Array(n);
    const spread = new Float32Array(n);
    const values = new Uint8Array(size * size);

    for (let c = 0; c < n; c += 1) {
        const x0 = (c % cols) * size;
        const y0 = ((c / cols) | 0) * size;
        const x1 = Math.min(width, x0 + size);
        const y1 = Math.min(height, y0 + size);
        let count = 0;
        for (let y = y0; y < y1; y += 2) for (let x = x0; x < x1; x += 2) values[count++] = light[y * width + x];
        const sorted = values.subarray(0, count).sort();
        const top = sorted[Math.floor(count * 0.8)];
        tone[c] = top;
        spread[c] = 1 - sorted[Math.floor(count * 0.5)] / (top || 1);
        let m = 0;
        for (let y = y0; y < y1; y += 2) {
            for (let x = x0; x < x1; x += 2) {
                if (light[y * width + x] < 0.95 * top) continue;
                const o = (y * width + x) * 4;
                for (let k = 0; k < 3; k += 1) planes[k][c] += data[o + k];
                m += 1;
            }
        }
        for (let k = 0; k < 3; k += 1) planes[k][c] /= m || 1;
    }

    return { size, cols, rows, tone, planes, spread };
}

/** The blocks that are bare paper, with or without writing on it, and the ones that are printed shading. */
function sortBlocks({ cols, rows, tone, planes, spread }) {
    const flat = (c) => spread[c] < 0.14 && tone[c] >= 24;
    const tint = (k, c) => planes[k][c] / (tone[c] + 1);
    const seen = new Uint8Array(tone.length);
    const shaded = new Uint8Array(tone.length);

    /** The new flat blocks next to block c, also across a thin line, that differ from it by no more than this. */
    const beside = (c, step, colour) => [[1, 0], [-1, 0], [0, 1], [0, -1], [2, 0], [-2, 0], [0, 2], [0, -2]].flatMap(([dx, dy]) => {
        const x = (c % cols) + dx;
        const y = ((c / cols) | 0) + dy;
        const t = y * cols + x;
        if (x < 0 || y < 0 || x >= cols || y >= rows || seen[t] || !flat(t)) return [];
        const same = Math.min(tone[t], tone[c]) >= (1 - step) * Math.max(tone[t], tone[c])
            && Math.abs(tint(0, t) - tint(0, c)) <= colour && Math.abs(tint(2, t) - tint(2, c)) <= colour;

        return same ? [t] : [];
    });
    /** Darker paper of the same colour on one side means that a strip of blocks is only the edge of a shadow. */
    const besideShadow = (blocks) => blocks.some((c) => {
        let darker = false;
        around(c, cols, rows, (t) => {
            darker ||= flat(t) && tone[t] < 0.93 * tone[c] && Math.abs(tint(0, t) - tint(0, c)) < 0.05 && Math.abs(tint(2, t) - tint(2, c)) < 0.05;
        });

        return darker;
    });
    const region = (blocks) => {
        blocks.forEach((c) => { seen[c] = 1; });
        for (let k = 0; k < blocks.length; k += 1) beside(blocks[k], 0.05, 0.025).forEach((t) => { seen[t] = 1; blocks.push(t); });

        return blocks;
    };

    const lightest = [...tone.keys()].filter(flat).sort((a, b) => tone[b] - tone[a]);
    const bare = region(lightest.slice(0, Math.ceil(lightest.length * 0.1)));
    for (let k = 0; k < bare.length; k += 1) {
        for (const t of beside(bare[k], 0.16, 0.07)) {
            if (seen[t]) continue; // reached through the one before
            const darker = region([t]);
            if (isBox(darker, cols, rows) && !besideShadow(darker)) darker.forEach((c) => { shaded[c] = 1; });
            else bare.push(...darker);
        }
    }

    return { bare, shaded };
}

/** Whether these blocks make an upright box inside the page, as printed shading does and a shadow hardly ever. */
function isBox(blocks, cols, rows) {
    if (blocks.length < 8) return false;
    const spans = new Map(); // first and last column of every row
    for (const c of blocks) {
        const [x, y] = [c % cols, (c / cols) | 0];
        if (x === 0 || y === 0 || x === cols - 1 || y === rows - 1) return false;
        const [from, to] = spans.get(y) ?? [x, x];
        spans.set(y, [Math.min(from, x), Math.max(to, x)]);
    }
    const all = [...spans.values()];
    const wide = Math.max(...all.map(([, to]) => to)) - Math.min(...all.map(([from]) => from)) + 1;
    const tall = Math.max(...spans.keys()) - Math.min(...spans.keys()) + 1;

    return all.reduce((sum, [from, to]) => sum + to - from + 1, 0) > 0.85 * wide * tall;
}

/**
 * The same light in smaller cells. The edge of a sharp shadow runs through the middle of a block, and there the lightest
 * paper within a few millimetres shows how much light there really is. Writing is thinner than that; pictures and
 * shading are left as they are.
 */
function followShadows({ size: blockSize, cols: blockCols, rows: blockRows, r, g, b, picture }, { width, height }, soft) {
    const size = Math.max(3, Math.round(Math.max(width, height) / CELLS));
    const cols = Math.ceil(width / size);
    const rows = Math.ceil(height / size);
    const fine = [r, g, b, picture].map((plane) => {
        const out = new Float32Array(cols * rows);
        for (let y = 0; y < rows; y += 1) {
            const by = Math.min(blockRows - 1, Math.max(0, ((y + 0.5) * size) / blockSize - 0.5));
            const above = (by | 0) * blockCols;
            const below = Math.min(blockRows - 1, (by | 0) + 1) * blockCols;
            for (let x = 0; x < cols; x += 1) {
                const bx = Math.min(blockCols - 1, Math.max(0, ((x + 0.5) * size) / blockSize - 0.5));
                const left = bx | 0;
                const right = Math.min(blockCols - 1, left + 1);
                const top = plane[above + left] + (bx - left) * (plane[above + right] - plane[above + left]);
                const bottom = plane[below + left] + (bx - left) * (plane[below + right] - plane[below + left]);
                out[y * cols + x] = top + (by - (by | 0)) * (bottom - top);
            }
        }

        return out;
    });

    const [red, green, blue, picturelike] = fine;
    // The lightest pixel in every quarter of a cell, and of those the darkest: on a slope that is the cell's middle.
    const quarters = new Uint8Array(4 * cols * rows);
    for (let y = 0; y < height; y += 1) {
        const row = ((2 * y / size) | 0) * 2 * cols;
        for (let x = 0; x < width; x += 1) {
            const q = row + ((2 * x / size) | 0);
            if (soft[y * width + x] > quarters[q]) quarters[q] = soft[y * width + x];
        }
    }
    let lightest = Float32Array.from({ length: cols * rows }, (_, c) => {
        const q = 4 * cols * ((c / cols) | 0) + 2 * (c % cols);

        return Math.min(...[quarters[q], quarters[q + 1], quarters[q + 2 * cols], quarters[q + 2 * cols + 1]].filter((v) => v > 0));
    });
    // Writing disappears when the light parts grow and then shrink again; the edge of a shadow stays where it is.
    lightest = shrink(grow(lightest, cols, rows, THICKEST), cols, rows, THICKEST);
    for (let c = 0; c < lightest.length; c += 1) {
        const share = lightest[c] / (0.299 * red[c] + 0.587 * green[c] + 0.114 * blue[c] + 1);
        const factor = 1 + Math.max(0, 1 - 2 * picturelike[c]) * (Math.min(1.6, Math.max(0.3, share)) - 1);
        red[c] *= factor;
        green[c] *= factor;
        blue[c] *= factor;
    }

    return { size, cols, rows, r: red, g: green, b: blue, picture: picturelike };
}

/** Gives every block that is not trusted the average of the trusted ones nearest to it. */
function fill(plane, trusted, cols, rows) {
    const value = Float32Array.from(plane);
    let known = Uint8Array.from(trusted);
    while (known.includes(0)) {
        const next = Uint8Array.from(known);
        for (let c = 0; c < value.length; c += 1) {
            if (known[c]) continue;
            let sum = 0;
            let m = 0;
            around(c, cols, rows, (t) => {
                if (known[t]) { sum += value[t]; m += 1; }
            });
            if (m > 0) { value[c] = sum / m; next[c] = 1; }
        }
        known = next;
    }

    return value;
}

/** Leaves out what is only one block wide or high: a part of a thick letter is not a picture. */
function atLeastTwoWide(plane, cols, rows) {
    const out = new Float32Array(plane.length);
    for (let y = 0; y < rows - 1; y += 1) {
        for (let x = 0; x < cols - 1; x += 1) {
            const square = [0, 1, cols, cols + 1].map((d) => y * cols + x + d);
            const least = Math.min(...square.map((c) => plane[c]));
            square.forEach((c) => { out[c] = Math.max(out[c], least); });
        }
    }

    return out;
}

function smooth(plane, cols, rows) {
    return plane.map((_, c) => {
        let sum = 0;
        let m = 0;
        around(c, cols, rows, (t) => { sum += plane[t]; m += 1; });

        return sum / m;
    });
}

/** Visits a block and its neighbours. */
function around(c, cols, rows, visit) {
    const x = c % cols;
    const y = (c / cols) | 0;
    for (let ny = Math.max(0, y - 1); ny <= Math.min(rows - 1, y + 1); ny += 1) {
        for (let nx = Math.max(0, x - 1); nx <= Math.min(cols - 1, x + 1); nx += 1) visit(ny * cols + nx);
    }
}
