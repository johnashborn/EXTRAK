// The phone page of a scan: photograph a page, shrink it, upload it at once, keep a numbered list.
// Only the server decides what is allowed; this script just makes it quick and shows what happened.
import Alpine from 'alpinejs';

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/** Long edge at most maxPx, upright by EXIF, as a JPEG blob (quality 0.85). */
async function shrink(file, maxPx) {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const scale = Math.min(1, maxPx / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(bitmap.width * scale));
    canvas.height = Math.max(1, Math.round(bitmap.height * scale));
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();

    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('no blob'))), 'image/jpeg', 0.85);
    });
}

async function send(url, options) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), ...(options.headers ?? {}) },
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

Alpine.data('scanPhone', () => ({
    pages: [],
    error: '',
    busy: false,
    replaceLast: false,
    max: 30,
    maxPx: 2000,
    pagesUrl: '',
    finishUrl: '',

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

    async picked(event) {
        const file = event.target.files[0];
        event.target.value = '';
        if (!file) return;

        this.error = '';
        let blob;
        try {
            blob = await shrink(file, this.maxPx);
        } catch {
            this.replaceLast = false;
            this.error = 'That file is not a photo.';
            return;
        }

        // Retake: the last page goes first, then the new one is sent.
        if (this.replaceLast) {
            this.replaceLast = false;
            const last = this.pages[this.pages.length - 1];
            if (last) {
                await this.remove(last);
                if (this.error) return;
            }
        }

        this.pages.push({ id: uuid(), status: 'uploading', blob, thumb: URL.createObjectURL(blob) });
        await this.upload(this.pages[this.pages.length - 1]);
    },

    async upload(page) {
        page.status = 'uploading';
        this.error = '';
        const form = new FormData();
        form.append('photo', page.blob, 'page.jpg');
        form.append('page_id', page.id);
        try {
            await send(this.pagesUrl, { method: 'POST', body: form });
            page.status = 'done';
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
            if (page.status !== 'failed') {
                await send(`${this.pagesUrl}/${page.id}`, { method: 'DELETE' });
            }
            this.drop(page);
        } catch (e) {
            this.error = e.message;
        } finally {
            this.busy = false;
        }
    },

    /** A new page: make sure an earlier cancelled Retake cannot make the next photo replace a page. */
    addPage() {
        this.replaceLast = false;
        this.$refs.camera.click();
    },

    /** Retake: open the camera at once (iOS refuses a picker opened after an await); the last page is replaced when a photo is picked. */
    retake() {
        if (!this.pages.length) return;
        this.replaceLast = true;
        this.$refs.camera.click();
    },

    async finish() {
        this.busy = true;
        this.error = '';
        try {
            await send(this.finishUrl, { method: 'POST' });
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
