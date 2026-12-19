// Runs the scanner's arithmetic away from the screen, so buttons keep working while a page is made. It keeps one photo
// at a time, and what it has already worked out for it. scanner.js sends the jobs.

import { blurOf } from './page-blur.js';
import { clean } from './page-clean.js';
import { findPage } from './page-finder.js';
import { flatten, turn } from './page-shape.js';

const SMALL = 1300; // pixels along the page: about 110 dots per inch on A4, where small print starts to suffer
const BLURRY = 0.00085; // of the page's long edge: eight-point print is hard to read above this

let photo = null;
let cut = null; // the page as it was last cut out of the photo: {corners, flat, cleaned, blur}

const jobs = {
    /** Keeps the photo and says where the page is in it. */
    open({ image }) {
        photo = image;
        cut = null;
        const { corners, found } = findPage(photo);

        return { corners, found };
    },

    /** The page inside the corners, cleaned or as photographed, and turned a number of quarters clockwise. */
    scan({ corners, cleaned, turns, maxPx }) {
        if (cut?.corners !== JSON.stringify(corners)) {
            const flat = flatten(photo, corners, maxPx);
            cut = { corners: JSON.stringify(corners), flat, cleaned: null, blur: blurOf(flat) };
        }
        if (cleaned) cut.cleaned ??= clean(cut.flat);
        const kept = cleaned ? cut.cleaned : cut.flat;
        const page = turn(kept, turns);
        const long = Math.max(page.width, page.height);

        return {
            // The answer is handed over, not copied, so what is kept here must not be the same bytes.
            image: page.data === kept.data ? { ...page, data: page.data.slice() } : page,
            small: long < SMALL,
            blurry: cut.blur !== null && cut.blur > BLURRY * long,
        };
    },

    close() {
        photo = null;
        cut = null;

        return {};
    },
};

self.onmessage = ({ data: { id, job, input } }) => {
    try {
        const answer = jobs[job](input);
        self.postMessage({ id, answer }, answer.image ? [answer.image.data.buffer] : []);
    } catch (error) {
        self.postMessage({ id, error: String(error) });
    }
};
