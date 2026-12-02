// EXTRACK front end: Alpine for the shell (menus, sidebar, toasts) and Motion for loading states.
import Alpine from 'alpinejs';
import { animate } from 'motion';

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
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
    trigger: null,
    get open() {
        return this.index !== null;
    },
    get current() {
        return this.open ? this.photos[this.index] : null;
    },
    show(i, el) {
        this.trigger = el;
        this.index = i;
        this.$nextTick(() => this.$refs.close?.focus());
    },
    close() {
        this.index = null;
        this.$nextTick(() => this.trigger?.focus());
    },
    step(direction) {
        if (!this.open) return;
        this.index = (this.index + direction + this.photos.length) % this.photos.length;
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
    get total() {
        return this.existing.filter((p) => !this.removing.includes(p.id)).length + this.items.length;
    },
    add(fileList) {
        let notImage = 0;
        let leftOut = 0;
        for (const file of [...fileList]) {
            const extension = file.name.split('.').pop().toLowerCase();
            if (!this.types.includes(extension) || !file.type.startsWith('image/')) {
                notImage++;
            } else if (this.items.some((i) => i.file.name === file.name && i.file.size === file.size && i.file.lastModified === file.lastModified)) {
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
    remove(index) {
        const [gone] = this.items.splice(index, 1);
        if (gone) URL.revokeObjectURL(gone.url);
        this.message = '';
        this.sync();
    },
    sync() {
        const transfer = new DataTransfer();
        this.items.forEach((i) => transfer.items.add(i.file));
        this.$refs.input.files = transfer.files;
    },
}));

window.extrack = extrack;
window.Alpine = Alpine;
Alpine.start();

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
        dialog.showModal();
        dialog.querySelector('[autofocus], textarea, input')?.focus();
        return;
    }
    const closer = event.target.closest?.('[data-dialog-close]');
    if (closer) closer.closest('dialog')?.close();
});

document.addEventListener('close', (event) => {
    if (event.target instanceof HTMLDialogElement) event.target.returnTarget?.focus();
}, true);
