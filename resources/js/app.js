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

// Coming back with the browser's back button restores the page from cache: clear any loading state.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    resetPageProgress();
    document.querySelectorAll('[aria-busy="true"]').forEach((el) => extrack.loading(el, false));
});
