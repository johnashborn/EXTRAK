// The phone page of a scan: photograph a page, look at the scan of it, keep it (it is sent at once), then send the lot.
// The scanner (scanner/) finds the page in the photo, flattens it and cleans it, all on the phone. Only the server
// decides what is allowed; this script just makes it quick and shows what happened.
import Alpine from 'alpinejs';
import { cornerEditor } from './scanner/corner-editor';
import { WHOLE_PHOTO } from './scanner/page-finder';
import { copyOf, readPhoto, Scanner, toFiles } from './scanner/scanner';

const LONGEST_VIEW = 1600; // pixels: the copy of the photo for the screen and the magnifier
const AT_THE_BORDER = 0.003; // of the photo: a page found this close to it may go on outside
const IN_REACH = 0.08; // of the photo: dots that a person has to place start away from the border, where a swipe means "back"

const scanner = new Scanner();
let photoNo = 0; // the photo being worked on; what still comes back for an earlier one is dropped

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const copy = (corners) => corners.map((corner) => [...corner]);

async function send(url, options) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), ...(options.headers ?? {}) },
    }).catch(() => {
        throw new Error('EXTRACK could not be reached. Check your connection.');
    });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error(body.errors?.photo?.[0] ?? body.message ?? 'Something went wrong. Try again.');
        error.status = response.status;
        throw error;
    }

    return body;
}

/** crypto.randomUUID only exists on https and localhost; the local demo reaches the phone over plain http. */
function uuid() {
    if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');

    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

Alpine.data('cornerEditor', cornerEditor);

Alpine.data('scanPhone', () => ({
    pages: [],
    error: '',
    busy: false,
    replaceLast: false,
    max: 30,
    maxPx: 2400,
    pagesUrl: '',
    finishUrl: '',

    // The photo that is being scanned.
    step: 'pages', // the list of pages, a 'look' at the scan, or its 'corners'
    working: '', // what the scanner is doing
    file: null,
    view: null, // a smaller copy of the photo, for the screen
    corners: copy(WHOLE_PHOTO), // of the page in the photo: 0 to 1, from the top left, clockwise
    cornersBefore: [],
    cutOff: false, // the page may go on outside the photo
    turns: 0, // quarters, clockwise
    cleaned: true, // stays as it is set for the next pages
    scan: null, // { blob, thumb, url, advice }
    closer: false, // the scan is shown large enough to read
    plain: false, // the scanner did not work, so this is the photo as it was taken

    init() {
        const el = this.$root;
        this.pagesUrl = el.dataset.pagesUrl;
        this.finishUrl = el.dataset.finishUrl;
        this.max = Number(el.dataset.maxPages);
        this.maxPx = Number(el.dataset.maxPx);
        // Pages already on the server (the page was reloaded): numbered, without a picture.
        this.pages = JSON.parse(el.dataset.pageIds).map((id) => ({ id, status: 'done', thumb: null, blob: null }));
    },

    get pending() {
        return this.pages.filter((p) => p.status !== 'done').length;
    },

    /** The number of the page that is being scanned. */
    get number() {
        return this.pages.length + (this.replaceLast ? 0 : 1);
    },

    /** The scan cannot be changed or kept yet. */
    get waiting() {
        return this.busy || this.working !== '';
    },

    /** Shows a step and moves the focus there, so that a screen reader follows. */
    go(step) {
        if (step === this.step) return;
        this.step = step;
        this.$nextTick(() => document.getElementById(`phone-${step}`)?.focus());
    },

    /** A photo was taken: finds the page in it. With clear edges the scan follows at once, otherwise the person sets the corners. */
    async picked(event) {
        const file = event.target.files[0];
        event.target.value = ''; // so that the same file can be picked again
        if (!file) return;

        const no = photoNo += 1;
        const from = this.step;
        this.error = '';
        this.working = 'Finding the page…';
        this.go('look');

        let photo;
        try {
            photo = await readPhoto(file);
        } catch {
            if (no !== photoNo) return;
            this.working = '';
            this.error = 'That file is not a photo.';
            if (from === 'pages') this.replaceLast = false;
            this.go(from);

            return;
        }
        if (no !== photoNo) return;

        this.dropScan();
        Object.assign(this, { file, view: copyOf(photo, LONGEST_VIEW), turns: 0, plain: false, closer: false });
        try {
            const { corners, found } = await scanner.open(photo);
            if (no !== photoNo) return;
            this.corners = found ? corners : corners.map((corner) => corner.map((v) => Math.min(1 - IN_REACH, Math.max(IN_REACH, v))));
            this.cutOff = found && corners.flat().some((v) => Math.min(v, 1 - v) < AT_THE_BORDER);
            if (found) {
                await this.make();
            } else {
                this.working = '';
                this.go('corners');
            }
        } catch {
            if (no === photoNo) await this.asTaken();
        }
    },

    /** Makes the scan out of the photo, with the corners, the turn and the look that are set. */
    async make() {
        const no = photoNo;
        this.error = '';
        this.working = 'Making the scan…';
        this.go('look');
        try {
            const scan = await scanner.scan({ corners: copy(this.corners), cleaned: this.cleaned, turns: this.turns, maxPx: this.maxPx });
            if (no === photoNo) this.show(scan, this.advice(scan));
        } catch {
            if (no === photoNo) await this.asTaken();
        }
    },

    /** The photo is still good when the scanner does not work on this phone: it is used as it was taken. */
    async asTaken() {
        const no = photoNo;
        try {
            const files = await toFiles(await readPhoto(this.file), this.maxPx);
            if (no !== photoNo) return;
            this.plain = true;
            this.show(files, 'This phone could not straighten the page. You can keep the photo as you took it.');
        } catch {
            if (no !== photoNo) return;
            this.leave();
            this.error = 'That photo could not be opened. Take it again.';
        }
    },

    show({ blob, thumb }, advice) {
        this.dropScan();
        this.scan = { blob, thumb, url: URL.createObjectURL(blob), advice };
        this.working = '';
    },

    /** What would make a better photo, if anything. It is advice: the page can be kept all the same. */
    advice({ small, blurry }) {
        if (this.cutOff) return 'Part of the page may be outside the photo. If so, retake it with the whole page in view.';
        if (small) return 'The page is small in this photo. Retake it from closer, so that small text can be read.';
        if (blurry) return 'The text looks blurry. Retake it: hold the phone still and tap the page to focus.';

        return '';
    },

    /** A tap shows that part of the scan large enough to read, and the next one the whole page again. */
    lookCloser(event) {
        const stage = this.$refs.stage;
        const page = event.currentTarget;
        const box = page.getBoundingClientRect();
        const pressed = event.detail > 0; // a key has no place on the page: it shows the middle
        const x = pressed ? (event.clientX - box.left) / box.width : 0.5;
        const y = pressed ? (event.clientY - box.top) / box.height : 0.5;
        this.closer = !this.closer;
        this.$nextTick(() => stage.scrollTo(page.offsetWidth * x - stage.clientWidth / 2, page.offsetHeight * y - stage.clientHeight / 2));
    },

    fixCorners() {
        this.cornersBefore = copy(this.corners);
        this.go('corners');
    },

    leaveCorners() {
        this.corners = this.cornersBefore;
        this.go('look');
    },

    useCorners() {
        this.cutOff = false; // a person has seen where the page ends

        return this.make();
    },

    useWholePhoto() {
        this.corners = copy(WHOLE_PHOTO);

        return this.useCorners();
    },

    turn() {
        this.turns = (this.turns + 1) % 4;

        return this.make();
    },

    /** The scan becomes a page of the list, in place of the last one after a Retake there, and is sent at once. */
    async keep() {
        const last = this.pages[this.pages.length - 1];
        if (this.replaceLast && last) {
            await this.remove(last);
            if (this.error) return;
        }
        const { blob, thumb } = this.scan;
        this.leave();
        this.pages.push({ id: uuid(), status: 'uploading', blob, thumb: URL.createObjectURL(thumb) });
        await this.upload(this.pages[this.pages.length - 1]);
    },

    /** Back to the list, without the photo. */
    leave() {
        photoNo += 1;
        scanner.close();
        this.dropScan();
        Object.assign(this, { working: '', file: null, view: null, replaceLast: false, closer: false });
        this.go('pages');
    },

    dropScan() {
        if (this.scan) URL.revokeObjectURL(this.scan.url);
        this.scan = null;
    },

    async upload(page) {
        page.status = 'uploading';
        this.error = '';
        const form = new FormData();
        form.append('photo', page.blob, 'page.jpg');
        form.append('page_id', page.id);
        this.pages.forEach((p) => form.append('page_ids[]', p.id)); // a late page still goes to its place
        try {
            await send(this.pagesUrl, { method: 'POST', body: form });
            page.status = 'done';
            page.blob = null; // the server has it
        } catch (e) {
            if (e.status === 422 || e.status === 409) {
                // The server's answer is final (not a photo, too many pages, link in use or expired): show it, drop the page.
                this.drop(page);
                this.error = e.message;

                return;
            }
            page.status = 'failed';
            this.error = `${e.message} Page ${this.pages.indexOf(page) + 1} was not sent. Tap "Try again".`;
        }
    },

    retry(page) {
        return this.upload(page);
    },

    drop(page) {
        if (page.thumb) URL.revokeObjectURL(page.thumb);
        this.pages = this.pages.filter((p) => p.id !== page.id);
    },

    async remove(page) {
        this.busy = true;
        this.error = '';
        try {
            // Also for a failed page: it may have arrived although its answer was lost.
            await send(`${this.pagesUrl}/${page.id}`, { method: 'DELETE' });
            this.drop(page);
        } catch (e) {
            // "Send to computer" names the pages to keep, so a page that never showed as sent can go without an answer.
            if (page.status === 'failed') this.drop(page);
            else this.error = e.message;
        } finally {
            this.busy = false;
        }
    },

    /** A new page: make sure an earlier cancelled Retake cannot make the next photo replace a page. */
    addPage() {
        this.replaceLast = false;
        this.$refs.camera.click();
    },

    /** Retake on the list: opens the camera at once (iOS refuses a picker opened after an await); the last page is replaced when the new one is kept. */
    retake() {
        if (!this.pages.length) return;
        this.replaceLast = true;
        this.$refs.camera.click();
    },

    async finish() {
        this.busy = true;
        this.error = '';
        try {
            await send(this.finishUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ page_ids: this.pages.map((p) => p.id) }),
            });
            window.location.reload(); // the server renders "Sent. You can put your phone away."
        } catch (e) {
            this.error = e.message;
            this.busy = false;
            if (e.status === 409) window.location.reload(); // the link changed: show the server's message
        }
    },
}));

window.Alpine = Alpine;
Alpine.start();
