// Tells a sharp photo of a page from a blurry one. An image is {data: RGBA bytes, width, height}.

import { lightness } from './planes.js';

/**
 * How wide the edges of the writing are, in pixels of blur: about 1 for a sharp page, 3 and more when it is hard to
 * read. Edges that run across and edges that run down are measured apart, because a moved phone blurs only one kind.
 * Null when there is too little writing to tell.
 */
export function blurOf(image) {
    const { width: w, height: h } = image;
    const light = lightness(image);
    const sample = [];
    for (let i = 0; i < light.length; i += 97) sample.push(light[i]);
    sample.sort((a, b) => a - b);
    const contrast = sample[Math.floor(sample.length * 0.9)] - sample[Math.floor(sample.length * 0.005)];
    if (contrast < 25) return null;

    const widths = [measure(light, w, h, 1, w, contrast), measure(light, h, w, w, 1, contrast)].filter((v) => v !== null);

    return widths.length ? Math.max(...widths) : null;
}

/** Median blur of the strong edges met while walking along lines (`step` apart) of the plane. */
function measure(plane, length, lines, step, next, contrast) {
    const found = [];
    for (let l = 8; l < lines - 8; l += 5) {
        const start = l * next;
        for (let x = 12; x < length - 12; x += 1) {
            const at = (d) => plane[start + (x + d) * step];
            const g = Math.abs(at(1) - at(-1)) / 2;
            if (g < 0.02 * contrast || g < Math.abs(at(2) - at(0)) / 2 || g <= Math.abs(at(0) - at(-2)) / 2) continue;
            const up = at(1) > at(-1) ? 1 : -1;
            let [low, high] = [0, 0];
            while (low > -11 && (at(low) - at(low - 1)) * up > 0.1 * g) low -= 1;
            while (high < 11 && (at(high + 1) - at(high)) * up > 0.1 * g) high += 1;
            const rise = Math.abs(at(high) - at(low));
            if (rise < 0.4 * contrast) continue;
            found.push(rise / (g * 2.507));
            x += high;
        }
    }
    if (found.length < 150) return null;
    found.sort((a, b) => a - b);

    return found[Math.floor(found.length / 2)];
}
