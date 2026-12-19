// Finds the sheet of paper in a photo. Plain arithmetic on pixels, so it runs in a worker and in the tests.
//
// On a small copy of the photo the writing is wiped out, so what is left has its strongest straight edges where the paper
// ends. Those lines are collected (a Hough transform), and every four that could be a sheet are scored by how much real
// edge lies under the sides and by whether the paper really stops at the corners. The best four win. When that finds no
// sheet, the search is done again with every detail, for white paper on a white table. Last, a frame printed on the page
// is told from the edge of the paper.

import { grow, shrink } from './planes.js';
import { outsideFrame } from './printed-frame.js';
import { alike, angleBetween, Fit, meet, straightLines, tighten } from './straight-lines.js';

const LONG_EDGE = 480; // the small copy
const WIPE = 5; // writing up to about twice this many pixels thick disappears
const MIN_AREA = 0.12; // of the photo
const CERTAIN = 0.4; // a lower score means "ask the person"
const A_GUESS = 0.3; // below this, the guess would only be in the way

/** The whole photo, used when no sheet is found. Corners run top left, top right, bottom right, bottom left, as 0 to 1. */
export const WHOLE_PHOTO = [[0, 0], [1, 0], [1, 1], [0, 1]];

/**
 * @param {{data: Uint8ClampedArray, width: number, height: number}} photo
 * @returns {{corners: number[][], found: boolean, score: number}}
 */
export function findPage(photo) {
    const { w, h, light, colour } = reduce(photo);
    const plain = blur(wipe(light, w, h), w, h, 1);
    const view = {
        w,
        h,
        plain: slopes(plain, w, h),
        fine: slopes(blur(light, w, h, 1), w, h),
        colour: slopes(blur(blur(colour, w, h, 2), w, h, 2), w, h),
        tone: plain,
    };
    // The sheet may run out of the photo, so the photo's own borders can stand in for a side.
    const lines = [[1, 0, 0], [1, 0, w - 1], [0, 1, 0], [0, 1, h - 1]].map(([cos, sin, rho]) => ({ cos, sin, rho, border: true }));
    let sheet = null;
    for (const planes of [[view.plain, view.colour], [view.fine]]) {
        const detail = planes.includes(view.fine);
        straightLines(planes, w, h).map((line) => tighten(line, planes, w, h)).forEach((line) => {
            if (!lines.some((other) => alike(line, other, w, h))) lines.push(line);
        });
        lines.forEach((line) => Object.assign(line, evidence(line, view, detail)));
        sheet = bestSheet(lines, view);
        if (sheet?.score >= CERTAIN) break;
    }
    if (!sheet || sheet.score < A_GUESS) return { corners: WHOLE_PHOTO, found: false, score: sheet?.score ?? 0 };

    const framed = outsideFrame(settle(sheet.corners, view, [4, 2]), view);
    const edge = framed ? settle(framed, view, [2, 1]) : settle(sheet.around, view, [4, 2]);
    const corners = edge.map(([x, y]) => [clamp(x / (w - 1)), clamp(y / (h - 1))]);

    return { corners, found: sheet.score >= CERTAIN, score: sheet.score };
}

const clamp = (v) => Math.min(1, Math.max(0, v));

/** The average of every cell (of some of its pixels, in a big photo): its lightness, and how colourful it is. */
function reduce({ data, width, height }) {
    const scale = Math.min(1, LONG_EDGE / Math.max(width, height));
    const w = Math.max(16, Math.round(width * scale));
    const h = Math.max(16, Math.round(height * scale));
    const r = new Float32Array(w * h);
    const g = new Float32Array(w * h);
    const b = new Float32Array(w * h);
    const count = new Float32Array(w * h);
    const column = Int32Array.from({ length: width }, (_, x) => Math.min(w - 1, Math.floor((x * w) / width)));
    const step = Math.max(1, Math.floor(1 / scale / 3));
    for (let y = 0; y < height; y += step) {
        const row = Math.min(h - 1, Math.floor((y * h) / height)) * w;
        for (let x = 0, i = y * width * 4; x < width; x += step, i += 4 * step) {
            const cell = row + column[x];
            r[cell] += data[i];
            g[cell] += data[i + 1];
            b[cell] += data[i + 2];
            count[cell] += 1;
        }
    }
    const light = new Float32Array(w * h);
    const colour = new Float32Array(w * h);
    for (let c = 0; c < w * h; c += 1) {
        const n = count[c] || 1;
        light[c] = (0.299 * r[c] + 0.587 * g[c] + 0.114 * b[c]) / n;
        colour[c] = Math.hypot(b[c] / n - light[c], r[c] / n - light[c]);
    }

    return { w, h, light, colour };
}

/** Takes out dark marks (writing, rules), then small bright ones (glints), and leaves large areas where they were. */
function wipe(plane, w, h) {
    const unmarked = shrink(grow(plane, w, h, WIPE), w, h, WIPE);

    return grow(shrink(unmarked, w, h, WIPE), w, h, WIPE);
}

function blur(plane, w, h, r) {
    const across = new Float32Array(w * h);
    const out = new Float32Array(w * h);
    const n = 2 * r + 1;
    for (let y = 0; y < h; y += 1) {
        for (let x = 0; x < w; x += 1) {
            let sum = 0;
            for (let k = -r; k <= r; k += 1) sum += plane[y * w + Math.min(w - 1, Math.max(0, x + k))];
            across[y * w + x] = sum / n;
        }
    }
    for (let y = 0; y < h; y += 1) {
        for (let x = 0; x < w; x += 1) {
            let sum = 0;
            for (let k = -r; k <= r; k += 1) sum += across[Math.min(h - 1, Math.max(0, y + k)) * w + x];
            out[y * w + x] = sum / n;
        }
    }

    return out;
}

function slopes(plane, w, h) {
    const gx = new Float32Array(w * h);
    const gy = new Float32Array(w * h);
    for (let y = 1; y < h - 1; y += 1) {
        for (let x = 1; x < w - 1; x += 1) {
            const i = y * w + x;
            gx[i] = (plane[i + 1] - plane[i - 1]) / 2;
            gy[i] = (plane[i + w] - plane[i - w]) / 2;
        }
    }

    return { gx, gy };
}

/**
 * Walks along a line and adds up, pixel by pixel, how much it looks like the edge of a sheet lying on its one side
 * (`up`, where x * cos + y * sin is larger) or on its other (`down`). Sums up to a point make any stretch quick to read.
 */
function evidence(line, { w, h, plain, fine, colour }, detail) {
    const reach = Math.ceil(Math.hypot(w, h));
    const up = new Float32Array(2 * reach + 2);
    const down = new Float32Array(2 * reach + 2);
    const { cos, sin, rho, border } = line;
    const score = (v) => v / (v + 4);
    for (let t = -reach; t <= reach; t += 1) {
        const x = rho * cos - t * sin;
        const y = rho * sin + t * cos;
        let lighter = 0; // towards the larger side
        let darker = 0;
        if (border) {
            if (x > -1 && y > -1 && x < w && y < h) lighter = darker = 1.7; // nobody can tell there
        } else if (x > 3 && y > 3 && x < w - 4 && y < h - 4) {
            for (let d = -1; d <= 1; d += 1) {
                const i = Math.round(y + d * sin) * w + Math.round(x + d * cos);
                const step = plain.gx[i] * cos + plain.gy[i] * sin;
                const thin = detail ? 0.6 * (fine.gx[i] * cos + fine.gy[i] * sin) : 0;
                const fade = -(colour.gx[i] * cos + colour.gy[i] * sin); // from a coloured table to plain paper
                // Paper is lighter than most tables; the other way round proves little (a picture on the page does it too).
                lighter = Math.max(lighter, step, thin, fade, Math.min(1.5, -step));
                darker = Math.max(darker, -step, -thin, -fade, Math.min(1.5, step));
            }
        }
        up[t + reach + 1] = up[t + reach] + score(lighter);
        down[t + reach + 1] = down[t + reach] + score(darker);
    }

    return { up, down, reach };
}

/** The share of real edge between two places on a line. */
function stretch(line, sums, from, to) {
    const at = (t) => sums[Math.min(sums.length - 1, Math.max(0, Math.round(t) + line.reach))];
    const [a, b] = from < to ? [from, to] : [to, from];

    return (at(b) - at(a)) / Math.max(1, Math.round(b) - Math.round(a));
}

/** The best four corners, and those `around` them when there are others nearly as good (otherwise the same ones). */
function bestSheet(lines, view) {
    const pairs = [];
    for (let i = 0; i < lines.length; i += 1) {
        for (let j = i + 1; j < lines.length; j += 1) {
            if (angleBetween(lines[i], lines[j]) < 0.6) pairs.push([lines[i], lines[j]]);
        }
    }

    const sheets = [];
    for (let i = 0; i < pairs.length; i += 1) {
        for (let j = i + 1; j < pairs.length; j += 1) {
            const [a, b] = pairs[i];
            const [c, d] = pairs[j];
            if (angleBetween(a, c) < 0.7) continue;
            const corners = [meet(a, c), meet(a, d), meet(b, d), meet(b, c)];
            if (!believable(corners, view)) continue;
            const score = sheetScore(corners, [a, d, b, c], view);
            if (score > 0.2) sheets.push({ corners, score });
        }
    }
    sheets.sort((a, b) => b.score - a.score);

    const ranked = sheets.slice(0, 60)
        .map(({ corners, score }) => ({ corners, score: score * (0.6 + 0.4 * evenness(corners, view)) }))
        .sort((a, b) => b.score - a.score);
    if (!ranked.length) return null;
    const [best] = ranked;
    // The best one is then something printed on the page, such as a table that fills it.
    const around = ranked
        .filter((sheet) => sheet.score > 0.9 * best.score && best.corners.every((corner) => within(corner, sheet.corners)))
        .reduce((a, b) => (area(b.corners) > area(a.corners) ? b : a));

    return { corners: fromTopLeft(best.corners), around: fromTopLeft(around.corners), score: best.score };
}

/** Whether a point lies inside four corners, or at most a few pixels outside. */
function within([x, y], corners) {
    const offs = corners.map(([x1, y1], i) => {
        const [x2, y2] = corners[(i + 1) % 4];

        return ((x2 - x1) * (y - y1) - (y2 - y1) * (x - x1)) / Math.hypot(x2 - x1, y2 - y1);
    });

    return Math.min(...offs) > -4 || Math.max(...offs) < 4;
}

const area = (c) => Math.abs(c.reduce((sum, [x, y], i) => sum + x * c[(i + 1) % 4][1] - c[(i + 1) % 4][0] * y, 0)) / 2;

/** Four corners, in order around the sheet, that a photo of a sheet could have. */
function believable(corners, { w, h }) {
    const slack = 0.03 * Math.max(w, h);
    if (corners.some((c) => !c || c[0] < -slack || c[1] < -slack || c[0] > w + slack || c[1] > h + slack)) return false;
    let turns = 0;
    for (let i = 0; i < 4; i += 1) {
        const [p, q, r] = [corners[(i + 3) % 4], corners[i], corners[(i + 1) % 4]];
        const [ux, uy, vx, vy] = [p[0] - q[0], p[1] - q[1], r[0] - q[0], r[1] - q[1]];
        const angle = Math.atan2(ux * vy - uy * vx, ux * vx + uy * vy);
        if (Math.abs(angle) < 0.85 || Math.abs(angle) > 2.3) return false; // outside 49 to 132 degrees
        turns += Math.sign(angle);
    }

    return Math.abs(turns) === 4 && area(corners) > MIN_AREA * w * h;
}

/** 0 to 1: real edge under all four sides, and a sheet that ends at its corners. `sides[k]` runs from corner k to k + 1. */
function sheetScore(corners, sides, { w, h }) {
    const cx = corners.reduce((s, c) => s + c[0], 0) / 4;
    const cy = corners.reduce((s, c) => s + c[1], 0) / 4;
    const place = (line, [x, y]) => -x * line.sin + y * line.cos;
    const found = sides.map((line, k) => {
        const from = place(line, corners[k]);
        const to = place(line, corners[(k + 1) % 4]);
        const sums = cx * line.cos + cy * line.sin > line.rho ? line.up : line.down;
        const length = Math.abs(to - from);
        const beyond = Math.max(10, 0.07 * length) * Math.sign(to - from);

        const along = (a, b) => stretch(line, sums, from + a * (to - from), from + b * (to - from));

        return {
            length,
            edge: along(0.03, 0.97),
            ends: Math.max(along(0.01, 0.07), along(0.93, 0.99)),
            before: line.border ? 1 : stretch(line, sums, from - beyond, from - 0.2 * beyond),
            after: line.border ? 1 : stretch(line, sums, to + 0.2 * beyond, to + beyond),
        };
    });
    const lengths = found.reduce((s, side) => s + side.length, 0);
    const mean = found.reduce((s, side) => s + side.edge * side.length, 0) / lengths;
    const weakest = Math.min(...found.map((side) => side.edge));
    // A picture or a table on the page also has strong edges. But there the paper's own sides go on past it, and its
    // edge stops at the margins instead of reaching the corners.
    const inside = Math.max(...found.map((side, k) => {
        const last = found[(k + 3) % 4];
        const next = found[(k + 1) % 4];
        const goesOn = Math.min(last.after / (last.edge + 0.05), next.before / (next.edge + 0.05));
        const reaches = side.ends / (side.edge + 0.05);

        return Math.max(clamp((goesOn - 0.35) / 0.45), clamp((0.65 - reaches) / 0.4));
    }));

    return (0.6 * mean + 0.4 * weakest) * (0.7 + 0.3 * Math.sqrt(area(corners) / (w * h))) * (1 - 0.6 * inside);
}

/** Share of the inside that looks like one piece of paper: about as light as its light parts. */
function evenness(corners, { w, h, tone }) {
    const values = [];
    for (let i = 1; i < 12; i += 1) {
        for (let j = 1; j < 12; j += 1) {
            const [u, v] = [i / 12, j / 12];
            const at = (k) => (1 - u) * (1 - v) * corners[0][k] + u * (1 - v) * corners[1][k] + u * v * corners[2][k] + (1 - u) * v * corners[3][k];
            const x = Math.min(w - 1, Math.max(0, Math.round(at(0))));
            const y = Math.min(h - 1, Math.max(0, Math.round(at(1))));
            values.push(tone[y * w + x]);
        }
    }
    values.sort((a, b) => a - b);
    const bright = values[Math.floor(values.length * 0.85)];

    return values.filter((v) => v > 0.5 * bright).length / values.length;
}

/** The same corners, clockwise from the one nearest the top left. */
function fromTopLeft(corners) {
    const cx = corners.reduce((s, c) => s + c[0], 0) / 4;
    const cy = corners.reduce((s, c) => s + c[1], 0) / 4;
    const round = [...corners].sort((p, q) => Math.atan2(p[1] - cy, p[0] - cx) - Math.atan2(q[1] - cy, q[0] - cx));
    const first = round.reduce((best, c, i) => (c[0] + c[1] < round[best][0] + round[best][1] ? i : best), 0);

    return [0, 1, 2, 3].map((i) => round[(first + i) % 4]);
}

/** Moves each side onto the edge pixels beside it (first within `nears[0]` pixels), then takes the corners again. */
function settle(corners, { w, h, plain, fine, colour }, nears) {
    const sides = corners.map((from, k) => {
        let [x1, y1] = from;
        let [x2, y2] = corners[(k + 1) % 4];
        for (const near of nears) {
            const length = Math.hypot(x2 - x1, y2 - y1);
            const [nx, ny] = [-(y2 - y1) / length, (x2 - x1) / length];
            const fit = new Fit();
            for (let t = 0.04; t <= 0.96; t += 1 / length) {
                for (let d = -near; d <= near; d += 0.5) {
                    const x = Math.round(x1 + (x2 - x1) * t + nx * d);
                    const y = Math.round(y1 + (y2 - y1) * t + ny * d);
                    if (x < 3 || y < 3 || x > w - 4 || y > h - 4) continue;
                    const i = y * w + x;
                    const edge = (p) => Math.abs(p.gx[i] * nx + p.gy[i] * ny);
                    const g = Math.max(edge(plain), 0.8 * edge(fine), edge(colour));
                    if (g > 1.5) fit.add(x, y, g * g);
                }
            }
            const line = fit.line();
            if (!line) break; // along the photo's border: leave it
            [[x1, y1], [x2, y2]] = [[x1, y1], [x2, y2]].map(([x, y]) => {
                const off = x * line.cos + y * line.sin - line.rho;

                return [x - off * line.cos, y - off * line.sin];
            });
        }
        const length = Math.hypot(x2 - x1, y2 - y1) || 1;
        const [cos, sin] = [-(y2 - y1) / length, (x2 - x1) / length];

        return { cos, sin, rho: x1 * cos + y1 * sin };
    });

    return corners.map((corner, k) => {
        const moved = meet(sides[(k + 3) % 4], sides[k]);

        return moved && Math.hypot(moved[0] - corner[0], moved[1] - corner[1]) < 0.04 * Math.max(w, h) ? moved : corner;
    });
}
