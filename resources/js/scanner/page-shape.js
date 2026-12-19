// The shape of a page: cut out of the photo and made flat, or turned. Plain arithmetic on pixels, so it runs in a worker
// and in the tests. An image is {data: RGBA bytes, width, height}.

import { squareTo, trueRatio } from './perspective.js';

/** The page seen straight from above, at most maxPx long and never larger than the photo can fill with real detail. */
export function flatten(photo, corners, maxPx) {
    const { data, width, height } = photo;
    const q = corners.map(([x, y]) => [x * (width - 1), y * (height - 1)]);
    const side = (a, b) => Math.hypot(q[a][0] - q[b][0], q[a][1] - q[b][1]);
    const ratio = trueRatio(q, width, height);
    const tall = Math.max(side(0, 3), side(1, 2), side(0, 1) / ratio, side(3, 2) / ratio);
    const scale = Math.min(1, maxPx / Math.max(tall, tall * ratio));
    const w = Math.max(16, Math.round(tall * ratio * scale));
    const h = Math.max(16, Math.round(tall * scale));
    const m = squareTo(q);
    const out = new Uint8ClampedArray(w * h * 4);
    const looks = scale > 0.6 ? 1 : 2; // several looks per pixel when the page is made much smaller

    const sums = new Float32Array(w * 3); // one row of the page
    const across = [m[0], m[3], m[6]].map((v) => v / (w * looks)); // one look to the right

    for (let y = 0, o = 0; y < h; y += 1) {
        sums.fill(0);
        for (let down = 0; down < looks; down += 1) {
            const v = (y + (down + 0.5) / looks) / h;
            let px = m[1] * v + m[2] + across[0] / 2;
            let py = m[4] * v + m[5] + across[1] / 2;
            let pz = m[7] * v + 1 + across[2] / 2;
            for (let x = 0; x < w * looks; x += 1, px += across[0], py += across[1], pz += across[2]) {
                const near = 1 / pz;
                const sx = Math.min(width - 1.001, Math.max(0, px * near));
                const sy = Math.min(height - 1.001, Math.max(0, py * near));
                const ax = sx - (sx | 0);
                const ay = sy - (sy | 0);
                const i = ((sy | 0) * width + (sx | 0)) * 4; // the four photo pixels around this place
                const k = i + width * 4;
                const w4 = ax * ay;
                const w3 = ay - w4;
                const w2 = ax - w4;
                const w1 = 1 - ax - w3;
                const s = ((x / looks) | 0) * 3;
                sums[s] += data[i] * w1 + data[i + 4] * w2 + data[k] * w3 + data[k + 4] * w4;
                sums[s + 1] += data[i + 1] * w1 + data[i + 5] * w2 + data[k + 1] * w3 + data[k + 5] * w4;
                sums[s + 2] += data[i + 2] * w1 + data[i + 6] * w2 + data[k + 2] * w3 + data[k + 6] * w4;
            }
        }
        for (let s = 0; s < w * 3; s += 3, o += 4) {
            out[o] = sums[s] / (looks * looks);
            out[o + 1] = sums[s + 1] / (looks * looks);
            out[o + 2] = sums[s + 2] / (looks * looks);
            out[o + 3] = 255;
        }
    }

    return { data: out, width: w, height: h };
}

/** A quarter turn clockwise, as many times as asked. */
export function turn(image, times) {
    let { data, width, height } = image;
    for (let n = ((times % 4) + 4) % 4; n > 0; n -= 1) {
        const from = new Uint32Array(data.buffer, data.byteOffset, width * height);
        const to = new Uint32Array(width * height);
        for (let y = 0; y < height; y += 1) for (let x = 0; x < width; x += 1) to[x * height + (height - 1 - y)] = from[y * width + x];
        [data, width, height] = [new Uint8ClampedArray(to.buffer), height, width];
    }

    return { data, width, height };
}
