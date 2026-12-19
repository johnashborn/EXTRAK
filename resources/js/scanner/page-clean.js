// Makes a flat page look like it came from a scanner: white paper, dark and sharp writing. Plain arithmetic on pixels, so
// it runs in a worker and in the tests. An image is {data: RGBA bytes, width, height}.

import { paperLight } from './page-light.js';
import { lightness } from './planes.js';

const SHARPEN = 1.1;
const STEPS = 400; // brightness compared with the paper, where STEPS is bare paper

const level = (v) => (v <= 0 ? 0 : v >= 1.27 ? 511 : (v * STEPS + 0.5) | 0);

/**
 * Evens out the light, takes out the colour of the lamp and the grain of the paper, and sharpens. Faint writing is made
 * darker; coloured ink, pictures and printed shading keep their colour.
 */
export function clean(image) {
    const { data, width, height } = image;
    const light = lightness(image);
    const soft = soften(light, width, height);
    const paper = paperLight(image, light, soft);
    if (!paper) return image; // no paper to go by (a picture fills the page): leave it as it is

    const { cols, rows, size } = paper;
    const out = new Uint8ClampedArray(data.length);
    const [writing, picture] = curves(light, paper, width, height);
    // Where the softened page is this light there is no writing near, so what is darker there is only grain.
    const bare = 0.99 - 1.2 * paper.grain;
    const tone = paper.r.map((v, c) => 0.299 * v + 0.587 * paper.g[c] + 0.114 * paper.b[c]);
    const row = [paper.r, paper.g, paper.b, paper.picture, tone].map((plane) => ({ plane, at: new Float32Array(cols + 1) }));
    out.fill(255);

    for (let y = 0, i = 0; y < height; y += 1) {
        // The light on the paper, between the middles of the cells: first down, for this row, then across.
        const by = Math.min(rows - 1, Math.max(0, (y + 0.5) / size - 0.5));
        const above = (by | 0) * cols;
        const below = Math.min(rows - 1, (by | 0) + 1) * cols;
        for (const { plane, at } of row) {
            for (let c = 0; c < cols; c += 1) at[c] = plane[above + c] + (by - (by | 0)) * (plane[below + c] - plane[above + c]);
            at[cols] = at[cols - 1];
        }
        const [red, green, blue, picturelike, lit] = row.map(({ at }) => at);
        for (let x = 0; x < width; x += 1, i += 1) {
            const bx = Math.min(cols - 1, Math.max(0, (x + 0.5) / size - 0.5));
            const c = bx | 0;
            const part = bx - c;
            const shade = picturelike[c] + part * (picturelike[c + 1] - picturelike[c]);
            const near = soft[i] / (lit[c] + part * (lit[c + 1] - lit[c]));
            if (near >= bare && shade === 0) continue; // bare paper stays white: most of the page
            const empty = near >= bare ? 1 : Math.max(0, 1 - (bare - near) / 0.02);
            const crisp = SHARPEN * (light[i] - soft[i]);
            const o = i * 4;
            const r = level((data[o] + crisp) / (red[c] + part * (red[c + 1] - red[c])));
            const g = level((data[o + 1] + crisp) / (green[c] + part * (green[c + 1] - green[c])));
            const b = level((data[o + 2] + crisp) / (blue[c] + part * (blue[c + 1] - blue[c])));
            const colour = Math.max(r, g, b) - Math.min(r, g, b);
            const dark = 0.55 * STEPS - (0.299 * r + 0.587 * g + 0.114 * b);
            const ink = colour > 50 && dark > 0 ? Math.min(1, (colour - 50) / 50) * Math.min(1, dark / 80) : 0;
            const p = Math.max(ink, shade);
            out[o] = writing[r] + p * (picture[r] - writing[r]) + (1 - p) * empty * (255 - writing[r]);
            out[o + 1] = writing[g] + p * (picture[g] - writing[g]) + (1 - p) * empty * (255 - writing[g]);
            out[o + 2] = writing[b] + p * (picture[b] - writing[b]) + (1 - p) * empty * (255 - writing[b]);
        }
    }
    trim(out, width, height);

    return { data: out, width, height };
}

/** What every brightness becomes, for writing and for pictures, as two lists of 0 to 255. */
function curves(light, { cols, rows, size, r, g, b, grain }, width, height) {
    // How dark the darkest ink is, so a page of faint print or pencil comes out dark too.
    const count = new Uint32Array(512);
    let total = 0;
    for (let y = 2; y < height - 2; y += 3) {
        const line = Math.min(rows - 1, (y / size) | 0) * cols;
        for (let x = 2; x < width - 2; x += 3) {
            const c = line + Math.min(cols - 1, (x / size) | 0);
            count[level(light[y * width + x] / (0.299 * r[c] + 0.587 * g[c] + 0.114 * b[c]))] += 1;
            total += 1;
        }
    }
    let ink = 0;
    for (let sum = 0; ink < 511; ink += 1) {
        sum += count[ink];
        if (sum > 0.006 * total) break;
    }
    const black = Math.min(0.5, Math.max(0.05, ink / STEPS));
    const white = Math.min(0.965, Math.max(0.86, 1 - 3 * grain)); // the grain between the letters stays white
    const writing = new Float32Array(512);
    const picture = new Float32Array(512);
    for (let i = 0; i < 512; i += 1) {
        const v = i / STEPS;
        const dark = Math.min(1, Math.max(0, (white - v) / (white - black)));
        writing[i] = 255 * (1 - dark ** 0.72); // below 1 makes faint strokes darker
        picture[i] = 255 * Math.min(1, Math.max(0, (v - 0.02) / 0.96));
    }

    return [writing, picture];
}

/** Whitens the sliver of table left along an edge, where bare paper follows within about 3 mm. */
function trim(out, width, height) {
    const bare = (i) => out[i * 4] > 235 && out[i * 4 + 1] > 235 && out[i * 4 + 2] > 235;
    const edge = (start, step, deep) => {
        let last = -1;
        for (let k = 0; k < deep; k += 1) if (!bare(start + k * step)) last = k;
        if (last < 0 || last > 0.7 * deep) return; // clean already, or something that belongs to the page
        for (let k = 0; k <= last; k += 1) out.fill(255, (start + k * step) * 4, (start + k * step) * 4 + 4);
    };
    const deep = Math.round(0.012 * Math.max(width, height));
    for (let x = 0; x < width; x += 1) {
        edge(x, width, deep);
        edge((height - 1) * width + x, -width, deep);
    }
    for (let y = 0; y < height; y += 1) {
        edge(y * width, 1, deep);
        edge(y * width + width - 1, -1, deep);
    }
}

/** A light blur (1 4 6 4 1), the base for sharpening. */
function soften(plane, w, h) {
    const across = new Uint8Array(w * h);
    const out = new Uint8Array(w * h);
    for (let y = 0, i = 0; y < h; y += 1) {
        for (let x = 0; x < w; x += 1, i += 1) {
            const a = x > 1 ? i - 2 : i - x;
            const b = x > 0 ? i - 1 : i;
            const d = x < w - 1 ? i + 1 : i;
            const e = x < w - 2 ? i + 2 : i - x + w - 1;
            across[i] = (plane[a] + plane[e] + 4 * (plane[b] + plane[d]) + 6 * plane[i] + 8) >> 4;
        }
    }
    for (let y = 0, i = 0; y < h; y += 1) {
        const a = -Math.min(2, y) * w;
        const b = -Math.min(1, y) * w;
        const d = Math.min(1, h - 1 - y) * w;
        const e = Math.min(2, h - 1 - y) * w;
        for (let x = 0; x < w; x += 1, i += 1) out[i] = (across[i + a] + across[i + e] + 4 * (across[i + b] + across[i + d]) + 6 * across[i] + 8) >> 4;
    }

    return out;
}
