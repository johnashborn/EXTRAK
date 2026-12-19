// The scanner as the phone page uses it: give it a photo, get a flat, clean page back. Nothing leaves the phone here.

const LONGEST_PHOTO = 4000; // pixels: what a 12 megapixel camera gives; more would only cost memory
const LONGEST_THUMB = 480;
const PATIENCE = 60_000; // ms before a job counts as failed
const QUALITY = 0.85;

/** The photo in a canvas, upright by its EXIF orientation. Fails when the file is not a picture. */
export async function readPhoto(file) {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    try {
        return copyOf(bitmap, LONGEST_PHOTO);
    } finally {
        bitmap.close?.();
    }
}

/** A copy in a canvas of its own, with its long edge no longer than `longest`. */
export function copyOf(picture, longest) {
    const scale = Math.min(1, longest / Math.max(picture.width, picture.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(picture.width * scale));
    canvas.height = Math.max(1, Math.round(picture.height * scale));
    const pen = canvas.getContext('2d', { willReadFrequently: true });
    pen.imageSmoothingQuality = 'high';
    pen.drawImage(picture, 0, 0, canvas.width, canvas.height);

    return canvas;
}

/** A canvas as the two JPEG files of a page, the page itself and a small one for the list. Empties the canvas. */
export async function toFiles(canvas, maxPx) {
    const page = Math.max(canvas.width, canvas.height) > maxPx ? copyOf(canvas, maxPx) : canvas;
    const files = { blob: await toJpeg(page), thumb: await toJpeg(copyOf(page, LONGEST_THUMB)) };
    release(page);
    release(canvas);

    return files;
}

function toJpeg(canvas) {
    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('The page could not be made into a file.'))), 'image/jpeg', QUALITY);
    });
}

/** Phones give canvases little room and free them late, so let go of the pixels at once. */
function release(canvas) {
    canvas.width = 0;
    canvas.height = 0;
}

export class Scanner {
    #worker = null;

    #waiting = new Map();

    #jobs = 0;

    /**
     * Takes a photo in (and empties its canvas), and says where the page is: corners from 0 to 1, from the top left,
     * clockwise. `found` is false when a person should set them.
     */
    open(canvas) {
        const { data, width, height } = canvas.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, canvas.width, canvas.height);
        release(canvas);

        return this.#ask('open', { image: { data, width, height } }, [data.buffer]);
    }

    /** The page inside the corners, as files, and whether it is too small in the photo or too blurry to read well. */
    async scan({ corners, cleaned, turns, maxPx }) {
        const { image, small, blurry } = await this.#ask('scan', { corners, cleaned, turns, maxPx });
        const canvas = document.createElement('canvas');
        canvas.width = image.width;
        canvas.height = image.height;
        canvas.getContext('2d').putImageData(new ImageData(image.data, image.width, image.height), 0, 0);

        return { ...await toFiles(canvas, maxPx), small, blurry };
    }

    /** Lets go of the photo, so the phone has its memory back before the camera opens again. */
    close() {
        if (this.#waiting.size) this.#fail(new Error('Nobody waits for this photo any more.'));
        else this.#worker?.postMessage({ job: 'close' });
    }

    #ask(job, input, handOver = []) {
        this.#worker ??= this.#start();
        const id = this.#jobs += 1;

        return new Promise((resolve, reject) => {
            const late = setTimeout(() => this.#fail(new Error('The scanner took too long.')), PATIENCE);
            this.#waiting.set(id, { resolve, reject, late });
            this.#worker.postMessage({ id, job, input }, handOver);
        });
    }

    #start() {
        const worker = new Worker(new URL('./worker.js', import.meta.url), { type: 'module' });
        worker.onmessage = ({ data: { id, answer, error } }) => {
            const job = this.#waiting.get(id);
            if (!job) return;
            this.#waiting.delete(id);
            clearTimeout(job.late);
            if (error) job.reject(new Error(error));
            else job.resolve(answer);
        };
        worker.onerror = () => this.#fail(new Error('The scanner does not run on this phone.'));

        return worker;
    }

    /** Gives up on everything that is waiting; the next photo starts a new worker. */
    #fail(error) {
        this.#worker?.terminate();
        this.#worker = null;
        this.#waiting.forEach(({ reject, late }) => {
            clearTimeout(late);
            reject(error);
        });
        this.#waiting.clear();
    }
}
