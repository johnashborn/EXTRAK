// EXTRACK front end: Alpine for the shell (menus, sidebar, toasts) and Motion for loading states and animations.
import Alpine from 'alpinejs';
import { animate } from 'motion';
import {
    bump, closeDialog, openDialog, playDashboard, reducedMotion, registerMotion, settleRows, shrinkAway, slidePhoto,
} from './motion';
import { canSplit, splitShares } from './even-split.js';
import { sameValues } from './form-values.js';

const spinning = new WeakMap(); // element -> { spinner, animation }

const extrack = {
    /**
     * A subtle loading state on a button or other element: aria-busy, a small spinner turned by Motion.
     * Call loading(el, false) to end it. With reduced motion the spinner stays still.
     */
    loading(el, on = true) {
        if (!el) return;
        if (!on) {
            const state = spinning.get(el);
            state?.animation?.stop();
            state?.spinner.remove();
            spinning.delete(el);
            el.removeAttribute('aria-busy');
            return;
        }
        if (spinning.has(el)) return;

        const spinner = document.createElement('span');
        spinner.className = 'spinner';
        spinner.setAttribute('aria-hidden', 'true');
        el.prepend(spinner);
        el.setAttribute('aria-busy', 'true');

        const animation = reducedMotion()
            ? null
            : animate(spinner, { rotate: 360 }, { duration: 0.8, ease: 'linear', repeat: Infinity });
        if (!reducedMotion()) animate(spinner, { opacity: [0, 1], scale: [0.6, 1] }, { duration: 0.18 });
        spinning.set(el, { spinner, animation });
    },

    /** Shows a toast through the shell's toast region. */
    toast(message, tone = 'success') {
        window.dispatchEvent(new CustomEvent('extrack-toast', { detail: { message, tone } }));
    },
};

/**
 * Photo gallery with a lightbox. Arrow keys step, Escape closes, Tab stays inside the lightbox,
 * and focus goes back to the thumbnail that opened it.
 */
Alpine.data('gallery', (photos = []) => ({
    photos,
    index: null,
    shown: null, // the photo on screen; kept while the viewer fades out
    trigger: null,
    get open() {
        return this.index !== null;
    },
    get current() {
        return this.photos[this.shown] ?? null;
    },
    show(i, el) {
        this.trigger = el;
        this.index = i;
        this.shown = i;
        this.$nextTick(() => {
            this.$refs.close?.focus();
            slidePhoto(this.$refs.photo, 0);
        });
    },
    close() {
        this.index = null;
        this.$nextTick(() => this.trigger?.focus());
    },
    step(direction) {
        if (!this.open) return;
        this.index = (this.index + direction + this.photos.length) % this.photos.length;
        this.shown = this.index;
        this.$nextTick(() => slidePhoto(this.$refs.photo, direction));
    },
    keydown(event) {
        if (!this.open) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            this.close();
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            this.step(1);
        } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            this.step(-1);
        } else if (event.key === 'Tab') {
            const items = [...this.$refs.box.querySelectorAll('button:not([hidden])')];
            const first = items[0];
            const last = items[items.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    },
}));

/**
 * Barangay checklist for the record form: lists only the chosen municipality's barangays, with search,
 * removable chips, Select all (on what the search shows) and Clear. Checkboxes post as barangay_ids[].
 */
Alpine.data('barangayPicker', ({ municipality = '', selected = [], options = [], names = {} }) => ({
    municipality: String(municipality || ''),
    selected: selected.map(Number),
    options,
    names,
    query: '',
    init() {
        this.$watch('municipality', () => {
            this.query = '';
            const keep = new Set(this.available.map((b) => b.id));
            this.selected = this.selected.filter((id) => keep.has(id));
        });
    },
    get available() {
        return this.options.filter((b) => String(b.m) === this.municipality);
    },
    get chosen() {
        return this.available.filter((b) => this.selected.includes(b.id));
    },
    matches(b) {
        return b.name.toLowerCase().includes(this.query.trim().toLowerCase());
    },
    visibleCount() {
        return this.available.filter((b) => this.matches(b)).length;
    },
    remove(id) {
        this.selected = this.selected.filter((x) => x !== id);
    },
    selectAll() {
        const ids = this.available.filter((b) => this.matches(b)).map((b) => b.id);
        this.selected = [...new Set([...this.selected, ...ids])];
    },
    clear() {
        this.selected = [];
    },
}));

/**
 * Campus and department filters: once a campus is chosen, only its department group is offered, and a department
 * of another campus is cleared. Without JavaScript every group stays listed and the server returns no records for a mismatch.
 */
function syncDepartmentOptions(root, campus) {
    const select = root.querySelector('[data-department-select]');
    if (!select) return null;
    select.querySelectorAll('optgroup[data-campus]').forEach((group) => {
        const off = campus !== '' && group.dataset.campus !== campus;
        group.hidden = off;
        group.disabled = off;
    });
    if (select.selectedOptions[0]?.parentElement.disabled) select.value = '';
    return select;
}

Alpine.data('departmentFilter', (campus = '') => ({
    campus: String(campus || ''),
    init() {
        this.sync();
        this.$watch('campus', () => this.sync());
    },
    sync() {
        syncDepartmentOptions(this.$el, this.campus);
    },
}));

/**
 * The invite / edit user form: the department is asked only for a Department Uploader, and only the chosen campus's
 * departments are offered. A department field that is not in use is disabled so it is not sent (the server refuses one
 * for any other role). Without JavaScript the field is always shown and left empty.
 */
Alpine.data('userForm', (campus = '', role = '') => ({
    campus: String(campus || ''),
    role: String(role || ''),
    init() {
        this.sync();
        this.$watch('campus', () => this.sync());
        this.$watch('role', () => this.sync());
    },
    sync() {
        const select = syncDepartmentOptions(this.$el, this.campus);
        if (select) select.disabled = this.role !== 'department_uploader';
    },
}));

/**
 * A target divided into shares (campuses here, departments on a campus's form): keeps "Unassigned" and the mismatch
 * warning live while typing, fills the share boxes evenly on request, and knows whether anything differs from what is
 * saved. Bind the total with x-model="total" and each share with x-model="shares[i]", in the order the remainder should
 * go out. A blank share counts as nothing. `saved` is given when the boxes start with something else (a refused save).
 */
Alpine.data('targetSplit', ({ total = '', shares = [], saved = { total, shares }, skip = [] }) => {
    const initial = { total: saved.total, shares: [...saved.shares] };

    return {
        total,
        shares,
        get dirty() {
            return !sameValues([initial.total, ...initial.shares], [this.total, ...this.shares]);
        },
        get sum() {
            return this.shares.reduce((sum, share) => sum + (Number(share) || 0), 0);
        },
        get unassigned() {
            return (Number(this.total) || 0) - this.sum;
        },
        /** No total yet means there is nothing to disagree with. */
        get mismatch() {
            return String(this.total ?? '').trim() !== '' && this.unassigned !== 0;
        },
        get canSplit() {
            return canSplit(this.total, this.shares.filter((_, i) => !skip[i]).length);
        },
        split() {
            if (this.canSplit) this.shares = splitShares(Number(this.total), this.shares, skip);
        },
        /** Back to what is saved. The bar holding the button goes away, so focus moves to the panel. */
        discard() {
            this.total = initial.total;
            this.shares = [...initial.shares];
            this.$root.querySelectorAll('[aria-invalid]').forEach((input) => input.removeAttribute('aria-invalid'));
            this.$root.focus({ preventScroll: true });
        },
    };
});

/**
 * Filters that apply themselves (repository and map): a changed filter reloads the results at once, typing in a
 * search box after a short pause. The page is fetched as usual and only its [data-live] parts are swapped (lists,
 * counts, Clear button, Export link), so focus stays put; then `filters:changed` tells the map to reload its pins.
 * Any failure falls back to a normal page load.
 */
Alpine.data('liveFilters', () => ({
    timer: null,
    request: null,
    init() {
        const form = this.$el.querySelector('form');
        form.addEventListener('change', (event) => {
            // A short wait lets departmentFilter clear a department that the new campus does not have.
            if (event.target.matches('select, input[type="date"]')) this.queue(form, 150);
        });
        form.addEventListener('input', (event) => {
            if (event.target.type === 'search') this.queue(form, 400);
        });
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            this.queue(form, 0);
        });
    },
    queue(form, delay) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.load(form), delay);
    },
    async load(form) {
        const params = new URLSearchParams();
        for (const [key, value] of new FormData(form)) {
            if (value !== '' && !(key === 'sort' && value === 'newest')) params.append(key, value);
        }
        // getAttribute, not form.action: a field named "action" (the activity log's filter) shadows that property.
        const target = new URL(form.getAttribute('action') || location.pathname, location.href);
        target.search = params.toString();
        const url = target.href;
        if (url === window.location.href) return;

        this.request?.abort();
        const request = new AbortController();
        this.request = request;
        const parts = document.querySelectorAll('[data-live]');
        parts.forEach((part) => part.setAttribute('aria-busy', 'true'));
        try {
            const response = await fetch(url, { headers: { Accept: 'text/html' }, signal: request.signal });
            if (!response.ok || response.redirected) throw new Error('reload');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (page.querySelector('[role="alert"]')) throw new Error('reload');
            parts.forEach((part) => {
                const fresh = page.querySelector(`[data-live="${part.dataset.live}"]`);
                if (!fresh) return;
                part.innerHTML = fresh.innerHTML;
                if (['results', 'places'].includes(part.dataset.live)) settleRows(part);
                if (fresh.hasAttribute('href')) part.setAttribute('href', fresh.getAttribute('href'));
            });
            window.history.replaceState(null, '', url);
            // The map page reloads its pins on this (map.js).
            window.dispatchEvent(new CustomEvent('filters:changed', { detail: { query: params.toString() } }));
        } catch (error) {
            if (error.name !== 'AbortError') window.location.assign(url);
        } finally {
            if (this.request === request) parts.forEach((part) => part.removeAttribute('aria-busy'));
        }
    },
}));

/**
 * The map page's "Find a town or barangay" box. A town stays when its name or one of its barangays matches; when only
 * barangays match, the town opens and shows just those. Clearing the box puts the list back, closing what it opened.
 * The list is swapped when the map filters change, so the search runs again on `filters:changed`.
 */
Alpine.data('placeSearch', () => ({
    query: '',
    shown: null,
    init() {
        window.addEventListener('filters:changed', () => this.apply());
    },
    apply() {
        const words = this.query.trim().toLowerCase();
        let shown = 0;
        this.$root.querySelectorAll('.map-town').forEach((town) => {
            const places = [...town.querySelectorAll('.map-places > li')];
            const townHit = town.dataset.search.split('|')[0].includes(words);
            const placeHits = places.filter((place) => place.dataset.search.includes(words));
            const keep = words === '' || townHit || placeHits.length > 0;
            town.hidden = !keep;
            places.forEach((place) => { place.hidden = keep && !townHit && !placeHits.includes(place); });
            if (keep && !townHit && words !== '' && !town.open) {
                town.open = true;
                town.dataset.searchOpened = '';
            } else if ((words === '' || townHit) && 'searchOpened' in town.dataset) {
                town.open = false;
                delete town.dataset.searchOpened;
            }
            if (keep) shown++;
        });
        this.shown = shown;
    },
}));

/**
 * Photo picker for the record form. Keeps the real file input in step with the thumbnails (DataTransfer),
 * so a normal post and the XHR upload both send exactly the photos shown.
 */
Alpine.data('photoPicker', ({ max = 15, types = [], existing = [], removing = [] }) => ({
    max,
    types,
    existing,
    removing: removing.map(Number),
    items: [],
    message: '',
    dragging: false,
    seq: 0,
    /** The new photos without any that is still shrinking away. */
    get kept() {
        return this.items.filter((i) => !i.gone);
    },
    get total() {
        return this.existing.filter((p) => !this.removing.includes(p.id)).length + this.kept.length;
    },
    add(fileList) {
        let notImage = 0;
        let leftOut = 0;
        for (const file of [...fileList]) {
            const extension = file.name.split('.').pop().toLowerCase();
            if (!this.types.includes(extension) || !file.type.startsWith('image/')) {
                notImage++;
            } else if (this.kept.some((i) => i.file.name === file.name && i.file.size === file.size && i.file.lastModified === file.lastModified)) {
                continue;
            } else if (this.total >= this.max) {
                leftOut++;
            } else {
                this.items.push({ file, url: URL.createObjectURL(file), key: ++this.seq });
            }
        }
        const notes = [];
        if (notImage) notes.push(`${notImage} ${notImage === 1 ? 'file was' : 'files were'} not a ${this.types.join(', ').toUpperCase()} image and ${notImage === 1 ? 'was' : 'were'} left out.`);
        if (leftOut) notes.push(`A record can have at most ${this.max} photos, so ${leftOut} ${leftOut === 1 ? 'photo was' : 'photos were'} left out.`);
        this.message = notes.join(' ');
        this.sync();
    },
    /** Takes the photo out of the file input at once, then lets its thumbnail shrink away. */
    async remove(item, el) {
        if (item.gone) return;
        item.gone = true;
        this.message = '';
        this.sync();
        await shrinkAway(el);
        this.items = this.items.filter((i) => i.key !== item.key);
        URL.revokeObjectURL(item.url);
    },
    sync() {
        const transfer = new DataTransfer();
        this.kept.forEach((i) => transfer.items.add(i.file));
        this.$refs.input.files = transfer.files;
    },
}));

/**
 * "Scan with my phone" in the report step. Starts a scan session, shows its QR code, and polls the session every 3 s
 * while the panel is open so the page count appears. The form posts the session id (scan_session_id); the server
 * turns the pages into the report when the record is saved. Choosing Soft copy, or Cancel, ends the session.
 */
Alpine.data('scanPanel', ({ endpoint, serviceId = null, scanId = '', copy = 'soft', needsFile = true, openMinutes = 15, savedAs = 'the report' }) => ({
    endpoint,
    serviceId,
    scanId: scanId ? String(scanId) : '',
    copy,
    needsFile,
    openMinutes,
    savedAs,
    chosen: false,
    open: false,
    busy: false,
    qr: '',
    url: '',
    localhost: false,
    state: 'waiting',
    pages: 0,
    error: '',
    timer: null,
    init() {
        this.$watch('copy', (value) => {
            if (value !== 'scanned' && this.scanId) this.cancel();
        });
        this.$watch('pages', (now, before) => {
            if (now > before) this.$nextTick(() => bump(this.$refs.status));
        });
        window.addEventListener('pagehide', () => this.stopPolling());
        // The form came back with errors: the session is still there, so show what it holds.
        if (this.scanId && this.copy === 'scanned') this.refresh(true);
        else this.scanId = '';
    },
    get message() {
        const n = this.pages;
        const received = `${n} ${n === 1 ? 'page' : 'pages'} received`;
        switch (this.state) {
            case 'waiting': return 'Waiting for your phone…';
            case 'connected': return n > 0 ? `Phone connected. ${received}` : 'Phone connected';
            case 'finished': return n > 0 ? `Your phone sent ${n} ${n === 1 ? 'page' : 'pages'}. ${n === 1 ? 'It' : 'They'} will be saved as ${this.savedAs} when you save this record.` : received;
            case 'expired': return 'This scan has expired. Press Start over to make a new QR code.';
            default: return '';
        }
    },
    async call(method, url, body) {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                ...(body ? { 'Content-Type': 'application/json' } : {}),
            },
            body: body ? JSON.stringify(body) : undefined,
        });
        if (!response.ok) throw new Error('request failed');
        return response.json();
    },
    async start() {
        this.busy = true;
        this.error = '';
        try {
            const kind = this.$refs.kind?.value; // only the "Other documents" rows have one; the phone shows it
            const body = await this.call('POST', this.endpoint, {
                ...(this.serviceId ? { service_id: this.serviceId } : {}),
                ...(kind ? { kind } : {}),
            });
            this.scanId = String(body.id);
            this.qr = body.qr;
            this.url = body.url;
            this.localhost = !!body.localhost;
            this.state = 'waiting';
            this.pages = 0;
            this.open = true;
            this.schedule();
        } catch {
            this.error = 'Could not start a phone scan. Try again.';
        } finally {
            this.busy = false;
        }
    },
    async end() {
        this.stopPolling();
        const id = this.scanId;
        this.scanId = '';
        if (!id) return;
        try {
            await this.call('DELETE', `${this.endpoint}/${id}`);
        } catch {
            // The server drops unused sessions on its own; nothing to show.
        }
    },
    async startOver() {
        this.busy = true;
        this.qr = '';
        await this.end();
        this.busy = false;
        await this.start();
    },
    async cancel() {
        this.busy = true;
        this.open = false;
        await this.end();
        this.busy = false;
        this.pages = 0;
        this.error = '';
    },
    async refresh(restore = false) {
        const id = this.scanId;
        if (!id) return;

        try {
            const body = await this.call('GET', `${this.endpoint}/${id}`);
            if (id !== this.scanId) return; // Start over or Cancel was pressed while waiting for this answer
            this.state = body.state;
            this.pages = body.pages;
            const over = ['consumed', 'cancelled', 'expired'].includes(body.state);
            if (restore) this.open = !over;
            if (over) {
                // Nothing more to wait for, and the form must not send an id the server will refuse.
                this.stopPolling();
                this.scanId = '';
                return;
            }
            this.schedule();
        } catch {
            if (id !== this.scanId) return;
            if (restore) this.open = true; // the form still holds the scan, so it must show
            this.schedule(); // a dropped connection: try again at the next beat
        }
    },
    schedule() {
        this.stopPolling();
        if (this.open) this.timer = setTimeout(() => this.refresh(), 3000);
    },
    stopPolling() {
        clearTimeout(this.timer);
        this.timer = null;
    },
}));

window.extrack = extrack;
window.Alpine = Alpine;
registerMotion(Alpine);
Alpine.start();
playDashboard();

// The page-load bar: a thin yellow line under the university band while the next page loads.
const bar = document.querySelector('[data-page-progress]');
let barAnimation = null;
const startPageProgress = () => {
    if (!bar || reducedMotion()) return;
    barAnimation?.stop();
    barAnimation = animate(bar, { scaleX: [0, 0.3, 0.75, 0.9] }, { duration: 6, times: [0, 0.08, 0.4, 1], ease: 'easeOut' });
};
const resetPageProgress = () => {
    barAnimation?.stop();
    if (bar) bar.style.transform = 'scaleX(0)';
};

// Plain forms marked data-loading-form show the loading state on their submit button.
// (The record form has its own upload progress in upload.js.)
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
    if (form.hasAttribute('data-loading-form')) extrack.loading(event.submitter || form.querySelector('[type="submit"]'));
    if (!form.hasAttribute('data-upload-form')) startPageProgress();
});

document.addEventListener('click', (event) => {
    const link = event.target.closest?.('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (link.target && link.target !== '_self') return;
    if (link.hasAttribute('download')) return;
    const url = new URL(link.href, window.location.href);
    if (url.origin !== window.location.origin || url.pathname.startsWith('/documents/')) return;
    if (url.pathname === window.location.pathname && url.hash) return;
    startPageProgress();
});

// Repository rows: a click anywhere on a tr.row-open[data-href] opens the record. Clicks on controls, text
// selections and other buttons are left alone; ctrl/meta-click and middle-click open a new tab. The title link
// stays the row's one real link for keyboard and screen-reader users.
const rowHref = (event) => {
    const row = event.target.closest?.('tr.row-open[data-href]');
    if (!row || event.defaultPrevented) return null;
    if (event.target.closest('a, button, input, select, textarea, label')) return null;
    if (window.getSelection().toString() !== '') return null;
    return row.dataset.href;
};

document.addEventListener('click', (event) => {
    if (event.button !== 0) return;
    const href = rowHref(event);
    if (!href) return;
    if (event.ctrlKey || event.metaKey) {
        window.open(href, '_blank', 'noopener');
        return;
    }
    startPageProgress();
    window.location.href = href;
});

document.addEventListener('auxclick', (event) => {
    if (event.button !== 1) return;
    const href = rowHref(event);
    if (!href) return;
    event.preventDefault();
    window.open(href, '_blank', 'noopener');
});

// Coming back with the browser's back button restores the page from cache: clear any loading state.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    resetPageProgress();
    document.querySelectorAll('[aria-busy="true"]').forEach((el) => extrack.loading(el, false));
});

// Confirmation dialogs: a button with data-dialog-open="id" opens that <dialog>; Escape and Cancel close it
// and focus returns to the button.
document.addEventListener('click', (event) => {
    const opener = event.target.closest?.('[data-dialog-open]');
    if (opener) {
        const dialog = document.getElementById(opener.dataset.dialogOpen);
        if (!dialog) return;
        dialog.returnTarget = opener;
        openDialog(dialog);
        dialog.querySelector('[autofocus], textarea, input')?.focus();
        return;
    }
    const closer = event.target.closest?.('[data-dialog-close]');
    if (closer) closeDialog(closer.closest('dialog'));
});

// Escape asks to close: play the same closing animation. (A second Escape closes at once; the browser insists.)
document.addEventListener('cancel', (event) => {
    if (!(event.target instanceof HTMLDialogElement)) return;
    event.preventDefault();
    closeDialog(event.target);
}, true);

document.addEventListener('close', (event) => {
    if (event.target instanceof HTMLDialogElement) event.target.returnTarget?.focus();
}, true);
