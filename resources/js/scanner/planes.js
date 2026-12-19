// Small tools for a plane of numbers: one value for every pixel, or for every block of a page, row by row.

/** The lightness of every pixel of an image ({data: RGBA bytes, width, height}), 0 to 255. */
export function lightness({ data, width, height }) {
    const light = new Uint8Array(width * height);
    for (let i = 0, o = 0; i < light.length; i += 1, o += 4) light[i] = 0.299 * data[o] + 0.587 * data[o + 1] + 0.114 * data[o + 2] + 0.5;

    return light;
}

/** Every place takes the largest value within `reach` places of it, across and down. */
export const grow = (plane, w, h, reach) => slide(plane, w, h, reach, 1);

/** Every place takes the smallest value within `reach` places of it, across and down. */
export const shrink = (plane, w, h, reach) => slide(plane, w, h, reach, -1);

function slide(plane, w, h, reach, sign) {
    const across = new Float32Array(w * h);
    const out = new Float32Array(w * h);
    for (let y = 0; y < h; y += 1) {
        for (let x = 0; x < w; x += 1) {
            let best = -Infinity;
            for (let k = y * w + Math.max(0, x - reach); k <= y * w + Math.min(w - 1, x + reach); k += 1) {
                if (sign * plane[k] > best) best = sign * plane[k];
            }
            across[y * w + x] = best;
        }
    }
    for (let y = 0; y < h; y += 1) {
        const last = Math.min(h - 1, y + reach) * w;
        for (let x = 0; x < w; x += 1) {
            let best = -Infinity;
            for (let k = Math.max(0, y - reach) * w + x; k <= last + x; k += w) if (across[k] > best) best = across[k];
            out[y * w + x] = sign * best;
        }
    }

    return out;
}
