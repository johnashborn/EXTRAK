// Pretend photos of pages for the scanner's tests, painted pixel by pixel. An image is {data: RGBA bytes, width, height}.

import { squareTo } from '../../resources/js/scanner/perspective.js';

/** The same little unevenness every time, -1 to 1, as the grain of paper and cameras. */
export function grain(x, y) {
    const v = Math.imul(Math.imul(x + 1, 374761393) ^ Math.imul(y + 1, 668265263), 1274126177);

    return ((v ^ (v >>> 16)) >>> 0) / 2147483648 - 1;
}

/** An image painted by a function that gives the colour [red, green, blue] of every pixel. */
export function paint(width, height, colour) {
    const data = new Uint8ClampedArray(width * height * 4);
    for (let y = 0, o = 0; y < height; y += 1) {
        for (let x = 0; x < width; x += 1, o += 4) {
            const speck = 3 * grain(x, y);
            const [r, g, b] = colour(x, y);
            data[o] = r + speck;
            data[o + 1] = g + speck;
            data[o + 2] = b + speck;
            data[o + 3] = 255;
        }
    }

    return { data, width, height };
}

/** Whether there is ink at this place (0 to 1 across and down) of a page full of writing. */
export const writing = (u, v) => u > 0.12 && u < 0.88 && v > 0.1 && v < 0.85 && (v * 40) % 1 < 0.35 && (u * 60) % 1 < 0.6 && (u * 9 + v * 31) % 1 < 0.85;

/** A photo of a sheet on a table. `corners` are the sheet's, in pixels; `sheet(u, v)` and `table(x, y)` give colours. */
export function photoOf(corners, { width = 900, height = 1200, sheet, table }) {
    const [a, b, c, d, e, f, g, h] = squareTo(corners);
    // The inverse of the map from the sheet to the photo.
    const back = [e - f * h, c * h - b, b * f - c * e, f * g - d, a - c * g, c * d - a * f, d * h - e * g, b * g - a * h, a * e - b * d];

    return paint(width, height, (x, y) => {
        const w = back[6] * x + back[7] * y + back[8];
        const u = (back[0] * x + back[1] * y + back[2]) / w;
        const v = (back[3] * x + back[4] * y + back[5]) / w;

        return u >= 0 && v >= 0 && u <= 1 && v <= 1 ? sheet(u, v) : table(x, y);
    });
}

/** The corners of a sheet (its width over its height is `ratio`) as a tilted phone sees them, in pixels. */
export function seenFrom({ lean = 0, side = 0, spin = 0, ratio = 210 / 297, away = 1.25 }, width = 900, height = 1200) {
    const focal = 0.75 * Math.max(width, height);

    return [[-1, -1], [1, -1], [1, 1], [-1, 1]].map(([sx, sy]) => {
        const [x0, y0] = [(sx * ratio) / 2, sy / 2];
        const [x1, y1] = [x0 * Math.cos(spin) - y0 * Math.sin(spin), x0 * Math.sin(spin) + y0 * Math.cos(spin)];
        const [y2, z2] = [y1 * Math.cos(lean), y1 * Math.sin(lean)];
        const [x3, z3] = [x1 * Math.cos(side), z2 + x1 * Math.sin(side)];

        return [width / 2 + (focal * x3) / (away + z3), height / 2 + (focal * y2) / (away + z3)];
    });
}

/** The average colour of a part of an image: from (x, y), so many pixels wide and high. */
export function average({ data, width }, x, y, wide, high) {
    const sum = [0, 0, 0];
    for (let row = y; row < y + high; row += 1) for (let col = x; col < x + wide; col += 1) for (let k = 0; k < 3; k += 1) sum[k] += data[(row * width + col) * 4 + k];

    return sum.map((v) => v / (wide * high));
}

/** The image as a camera that is out of focus sees it (or, with `down` 0, one that moved sideways). */
export function blurred({ data, width, height }, across, down = across) {
    const pass = (from, reach, step, length) => {
        const to = new Uint8ClampedArray(from.length);
        for (let i = 0; i < width * height; i += 1) {
            const at = step === 1 ? i % width : Math.floor(i / width);
            for (let k = 0; k < 3; k += 1) {
                let sum = 0;
                for (let d = -reach; d <= reach; d += 1) sum += from[(i + (Math.min(length - 1, Math.max(0, at + d)) - at) * step) * 4 + k];
                to[i * 4 + k] = sum / (2 * reach + 1);
            }
            to[i * 4 + 3] = 255;
        }

        return to;
    };
    let out = data;
    for (let n = 0; n < 2; n += 1) out = pass(pass(out, across, 1, width), down, width, height);

    return { data: out, width, height };
}
