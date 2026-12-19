// Straight lines in a picture, as {cos, sin, rho}: the points where x * cos + y * sin = rho. The slopes of a plane say at
// every place how fast it gets lighter to the right (gx) and downwards (gy).

const ANGLES = 120; // 1.5 degrees each
const RHO_STEP = 2; // pixels
const MAX_LINES = 18; // per layer

/** The strongest straight edges (a Hough transform). */
export function straightLines(planes, w, h) {
    const reach = Math.ceil(Math.hypot(w, h));
    const rhos = Math.ceil((2 * reach) / RHO_STEP) + 1;
    const votes = new Float32Array(ANGLES * rhos);
    const cos = Float32Array.from({ length: ANGLES }, (_, a) => Math.cos((a * Math.PI) / ANGLES));
    const sin = Float32Array.from({ length: ANGLES }, (_, a) => Math.sin((a * Math.PI) / ANGLES));

    for (let y = 2; y < h - 2; y += 1) {
        for (let x = 2; x < w - 2; x += 1) {
            const i = y * w + x;
            let gx = 0;
            let gy = 0;
            let size = 0;
            for (const plane of planes) {
                const s = Math.hypot(plane.gx[i], plane.gy[i]);
                if (s > size) { gx = plane.gx[i]; gy = plane.gy[i]; size = s; }
            }
            if (size < 1.5) continue;
            const weight = size / (size + 6);
            const middle = Math.round((((Math.atan2(gy, gx) + Math.PI) % Math.PI) / Math.PI) * ANGLES);
            for (let d = -2; d <= 2; d += 1) {
                const a = (middle + d + ANGLES) % ANGLES;
                votes[a * rhos + Math.round((x * cos[a] + y * sin[a] + reach) / RHO_STEP)] += weight;
            }
        }
    }

    const lines = [];
    while (lines.length < MAX_LINES) {
        let best = 0;
        for (let i = 1; i < votes.length; i += 1) if (votes[i] > votes[best]) best = i;
        if (votes[best] < 0.12 * Math.min(w, h)) break;
        const a = Math.floor(best / rhos);
        const r = best % rhos;
        lines.push({ cos: cos[a], sin: sin[a], rho: r * RHO_STEP - reach });
        // Clear the peak's surroundings, also across the wrap at 180 degrees, where rho changes sign.
        for (let da = -4; da <= 4; da += 1) {
            const wrapped = a + da < 0 || a + da >= ANGLES;
            const row = ((a + da + ANGLES) % ANGLES) * rhos;
            const middle = wrapped ? Math.round((2 * reach) / RHO_STEP) - r : r;
            for (let k = Math.max(0, middle - 4); k <= Math.min(rhos - 1, middle + 4); k += 1) votes[row + k] = 0;
        }
    }

    return lines;
}

/** The same line, laid exactly along the edge pixels beside it: a degree too many would miss the far end of a page. */
export function tighten(line, planes, w, h) {
    let { cos, sin, rho } = line;
    const reach = Math.ceil(Math.hypot(w, h));
    for (const near of [3, 1.5]) {
        const fit = new Fit();
        for (let t = -reach; t <= reach; t += 1) {
            for (let d = -near; d <= near; d += 0.75) {
                const x = Math.round((rho + d) * cos - t * sin);
                const y = Math.round((rho + d) * sin + t * cos);
                if (x < 3 || y < 3 || x > w - 4 || y > h - 4) continue;
                const i = y * w + x;
                for (const plane of planes) {
                    const size = Math.hypot(plane.gx[i], plane.gy[i]);
                    if (size > 1.5 && Math.abs(plane.gx[i] * cos + plane.gy[i] * sin) > 0.97 * size) fit.add(x, y, size / (size + 6));
                }
            }
        }
        const better = fit.line();
        if (!better || Math.abs(better.cos * cos + better.sin * sin) < 0.998) return line;
        ({ cos, sin, rho } = better);
    }

    return { cos, sin, rho };
}

/** The straight line through weighted points. */
export class Fit {
    constructor() {
        [this.sum, this.sx, this.sy, this.sxx, this.sxy, this.syy] = [0, 0, 0, 0, 0, 0];
    }

    add(x, y, weight) {
        this.sum += weight;
        this.sx += weight * x;
        this.sy += weight * y;
        this.sxx += weight * x * x;
        this.sxy += weight * x * y;
        this.syy += weight * y * y;
    }

    line() {
        if (this.sum === 0) return null;
        const mx = this.sx / this.sum;
        const my = this.sy / this.sum;
        const along = 0.5 * Math.atan2(2 * (this.sxy / this.sum - mx * my), this.sxx / this.sum - mx * mx - (this.syy / this.sum - my * my));
        const cos = -Math.sin(along);
        const sin = Math.cos(along);

        return { cos, sin, rho: mx * cos + my * sin };
    }
}

/** In radians, 0 to a quarter turn. */
export const angleBetween = (a, b) => Math.acos(Math.min(1, Math.abs(a.cos * b.cos + a.sin * b.sin)));

/** Whether two lines run along the same edge. */
export function alike(a, b, w, h) {
    if (angleBetween(a, b) > 0.05) return false;
    const off = (line, x, y) => x * line.cos + y * line.sin - line.rho;
    const [cx, cy] = [w / 2, h / 2];
    const foot = [cx - off(a, cx, cy) * a.cos, cy - off(a, cx, cy) * a.sin]; // the point of a nearest the middle

    return Math.abs(off(b, ...foot)) < 4;
}

/** Where two lines cross, or null when they never do. */
export function meet(a, b) {
    const d = a.cos * b.sin - a.sin * b.cos;
    if (Math.abs(d) < 1e-6) return null;

    return [(a.rho * b.sin - b.rho * a.sin) / d, (b.rho * a.cos - a.rho * b.cos) / d];
}
