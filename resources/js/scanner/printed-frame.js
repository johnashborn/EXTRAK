// Tells a frame that is printed on the page, as on a certificate, from the edge of the paper. The slopes of a plane say at
// every place how fast it gets lighter to the right (gx) and downwards (gy).

import { squareTo, through, trueRatio } from './perspective.js';

// How far outside a frame the paper may end, as a share of the page's short side.
const MARGINS = [0.01, 0.16];
const CLOSEST_FRAME = 0.025; // 5 mm on A4
const MARGIN_STEPS = 60;
const CLEAR_EDGE = 0.4; // steps of lightness per pixel

/**
 * A printed frame has a stronger edge than white paper on a white table. Then the paper's own edge is a little outside it,
 * fainter, and about equally far on every side. Returns those corners, or null when there is no such edge.
 */
export function outsideFrame(corners, { w, h, fine, tone }) {
    const ratio = trueRatio(corners, w, h);
    const [wide, tall] = [Math.max(1, ratio), Math.max(1, 1 / ratio)]; // the short side of the page is 1
    const map = squareTo(corners);
    const moved = (k, [top, right, bottom, left]) => through(
        map,
        k === 0 || k === 3 ? -left / wide : 1 + right / wide,
        k < 2 ? -top / tall : 1 + bottom / tall,
    );
    const side = (k, margin) => [moved(k, Array(4).fill(margin)), moved((k + 1) % 4, Array(4).fill(margin))];
    const margins = Array.from({ length: MARGIN_STEPS }, (_, n) => MARGINS[0] + (n / (MARGIN_STEPS - 1)) * (MARGINS[1] - MARGINS[0]));

    const edges = [0, 1, 2, 3].map((k) => {
        const seen = margins.map((margin) => edgeAlong(...side(k, margin), fine, w, h));

        return {
            hidden: seen.filter((v) => v === null).length > 0.5 * seen.length, // the paper runs out of the photo there
            at: margins.filter((margin, n) => margin > CLOSEST_FRAME && seen[n] > CLEAR_EDGE && seen[n] >= seen[n - 1] && seen[n] >= (seen[n + 1] ?? 0)),
        };
    });
    if (edges.filter((edge) => edge.hidden).length > 2) return null;
    // One of the sides may lie on the paper's edge already: the faint one among strong ones.
    const own = [0, 1, 2, 3].map((k) => edgeAlong(...side(k, 0), fine, w, h) ?? 0);
    const right = own.map((v) => v > CLEAR_EDGE && v < 0.3 * Math.max(...own.map(Math.abs)));

    for (const margin of edges.flatMap((edge) => edge.at).sort((a, b) => b - a)) {
        const near = edges.map((edge) => Math.max(0, ...edge.at.filter((m) => m <= margin && m > 0.42 * margin)));
        if (near.some((m, k) => m === 0 && !edges[k].hidden && !right[k])) continue;
        const known = near.filter((m) => m > 0);
        if (known.length < 2) continue;
        const all = near.map((m, k) => m || (right[k] ? 0 : known.reduce((sum, v) => sum + v, 0) / known.length));
        if (samePaper(all)) return [0, 1, 2, 3].map((k) => moved(k, all));
    }

    return null;

    /** Whether the strip between the frame and that edge is as light as the paper inside the frame: not a folder below. */
    function samePaper(all) {
        let same = 0;
        let count = 0;
        all.forEach((margin, k) => {
            const strips = [0.75 * margin, -0.08].map((m) => side(k, m));
            for (let t = 0.1; t < 0.95; t += 0.1) {
                const [strip, inner] = strips.map(([p, q]) => {
                    const x = Math.round(p[0] + (q[0] - p[0]) * t);
                    const y = Math.round(p[1] + (q[1] - p[1]) * t);

                    return x < 0 || y < 0 || x >= w || y >= h ? null : tone[y * w + x];
                });
                if (strip === null || inner === null) continue;
                count += 1;
                if (strip > 0.86 * inner && strip < 1.16 * inner) same += 1;
            }
        });

        return same > 0.75 * count;
    }
}

/**
 * How clear a faint edge of the paper is from end to end of a line: how much lighter it gets towards the page, in the
 * second weakest of eight pieces. (The far side of the paper's own shadow gets darker towards the page.) Null when most
 * of the line is outside the photo.
 */
function edgeAlong([x1, y1], [x2, y2], { gx, gy }, w, h) {
    const length = Math.hypot(x2 - x1, y2 - y1);
    const [nx, ny] = [-(y2 - y1) / length, (x2 - x1) / length];
    const pieces = [];
    for (let piece = 0; piece < 8; piece += 1) {
        let sum = 0;
        let count = 0;
        const steps = Math.ceil(length / 8);
        for (let s = 0; s < steps; s += 1) {
            const t = 0.02 + 0.96 * ((piece + s / steps) / 8);
            const x = Math.round(x1 + (x2 - x1) * t);
            const y = Math.round(y1 + (y2 - y1) * t);
            if (x < 2 || y < 2 || x > w - 3 || y > h - 3) continue;
            sum += gx[y * w + x] * nx + gy[y * w + x] * ny;
            count += 1;
        }
        if (count > 0.5 * steps) pieces.push(sum / count);
    }

    return pieces.length < 5 ? null : pieces.sort((a, b) => a - b)[1];
}
