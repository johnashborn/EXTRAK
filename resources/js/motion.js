// Every interface animation and its timing, on the Motion library (motion.dev). Pages are always sent in their
// finished state; this file only plays the way there. With "reduce motion" on, every change is immediate.
import { animate, inView, stagger } from 'motion';

const OPEN = { type: 'spring', visualDuration: 0.2, bounce: 0.25 };
const CLOSE = { duration: 0.14, ease: 'easeIn' };
const SETTLE = [0.22, 1, 0.36, 1];

// Hidden state of each x-motion shape. The shown state is the element's normal look.
const SHAPES = {
    fade: { opacity: 0 },
    pop: { opacity: 0, transform: 'translateY(-8px) scale(0.96)' },
    toast: { opacity: 0, transform: 'translateY(16px) scale(0.96)' },
    thumb: { opacity: 0, transform: 'translateY(0px) scale(0.8)' },
    dialog: { opacity: 0, transform: 'translateY(12px) scale(0.97)' },
};
const SHOWN = { opacity: 1, transform: 'translateY(0px) scale(1)' };

export const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const shownState = (hidden) => Object.fromEntries(Object.keys(hidden).map((key) => [key, SHOWN[key]]));
const clearStyles = (el, keys) => keys.forEach((key) => { el.style[key] = ''; });

const frame = () => new Promise(requestAnimationFrame);

/**
 * Resolves when the animation ends, or shortly after it should have: nothing may wait on a lost animation. The two
 * extra frames let Motion write its last values first, so styles cleared afterwards stay cleared.
 */
const ended = (animation, seconds) => Promise.race([
    animation.finished.then(frame).then(frame),
    new Promise((resolve) => { setTimeout(resolve, seconds * 1000 + 200); }),
]);

/** Plays from a hidden state to the normal look, then leaves no inline styles behind. */
const enter = (el, hidden) => {
    Object.assign(el.style, hidden);
    const shown = shownState(hidden);
    return animate(el, Object.fromEntries(Object.keys(hidden).map((key) => [key, [hidden[key], shown[key]]])), OPEN);
};

/* ------------------------------------------------------------------ x-motion (with x-show) */

/**
 * True when an x-show around this element is closing too. Alpine makes the outer one wait for the inner one, and would
 * then hide it even if it had been opened again in between, so the inner one goes at once.
 */
const leavingWithParent = (el) => {
    for (let parent = el.parentElement; parent; parent = parent.parentElement) if (parent._x_hidePromise) return true;
    return false;
};

/**
 * x-motion.pop | .toast | .fade | .thumb | .unfold: how an x-show element opens and closes. `.appear` also plays it
 * when the element first arrives. Alpine calls in() and out() through the same hook its own x-transition uses; a
 * change of mind halfway carries on from where the element is.
 */
export function registerMotion(Alpine) {
    Alpine.directive('motion', (el, { modifiers }) => {
        const unfolds = modifiers.includes('unfold');
        const hidden = SHAPES[modifiers.find((name) => SHAPES[name])] ?? SHAPES.fade;
        const keys = unfolds ? ['height', 'opacity', 'overflow', 'paddingTop', 'paddingBottom'] : Object.keys(hidden);
        let turn = 0;
        let closing = false;
        let playing = null;

        const settle = async (animation, seconds, mine, then) => {
            playing = animation;
            await ended(animation, seconds);
            if (mine === turn) then();
        };
        const still = (done) => {
            playing?.stop();
            clearStyles(el, keys);
            done();
        };

        const folded = { height: 0, paddingTop: 0, paddingBottom: 0, opacity: 0 };
        const fold = () => Object.assign(el.style, { overflow: 'hidden', height: '0px', paddingTop: '0px', paddingBottom: '0px', opacity: 0 });
        const unfold = (mine, after) => {
            clearStyles(el, keys);
            const style = getComputedStyle(el);
            const full = { height: el.offsetHeight, paddingTop: parseFloat(style.paddingTop), paddingBottom: parseFloat(style.paddingBottom), opacity: 1 };
            fold();
            settle(animate(el, Object.fromEntries(Object.keys(full).map((key) => [key, [folded[key], full[key]]])), { duration: 0.28, ease: SETTLE }), 0.28, mine, () => {
                clearStyles(el, keys);
                after();
            });
        };

        el._x_transition = {
            in(before = () => {}, after = () => {}) {
                const mine = ++turn;
                const resumed = closing;
                closing = false;
                if (reducedMotion()) {
                    before();
                    still(after);
                    return;
                }
                if (unfolds) {
                    fold();
                    before();
                    // Alpine shows nested x-show parts (the QR code) a frame later, so measure after that.
                    Alpine.nextTick(() => frame().then(() => { if (mine === turn) unfold(mine, after); }));
                    return;
                }
                const animation = resumed ? animate(el, shownState(hidden), OPEN) : enter(el, hidden);
                before();
                settle(animation, 0.5, mine, () => {
                    clearStyles(el, keys);
                    after();
                });
            },
            out(before = () => {}, after = () => {}) {
                const mine = ++turn;
                closing = true;
                before();
                if (reducedMotion() || leavingWithParent(el)) {
                    closing = false;
                    still(after);
                    return;
                }
                if (unfolds) {
                    el.style.overflow = 'hidden';
                    el.style.height = `${el.offsetHeight}px`;
                }
                // The end styles stay on: Alpine hides the element a moment later, and the next in() replaces them.
                settle(animate(el, unfolds ? folded : hidden, unfolds ? { duration: 0.2, ease: 'easeInOut' } : CLOSE), 0.2, mine, () => {
                    closing = false;
                    after();
                });
            },
        };

        if (modifiers.includes('appear') && !reducedMotion()) {
            const mine = ++turn;
            settle(enter(el, hidden), 0.5, mine, () => clearStyles(el, keys));
        }
    }).before('show');
}

/* ------------------------------------------------------------------ dialogs and the photo viewer */

export function openDialog(dialog) {
    dialog.classList.remove('is-closing');
    dialog.showModal();
    if (reducedMotion()) return;
    ended(enter(dialog, SHAPES.dialog), 0.5).then(() => {
        if (!dialog.classList.contains('is-closing')) clearStyles(dialog, ['opacity', 'transform']);
    });
}

export async function closeDialog(dialog) {
    if (!dialog.open || dialog.classList.contains('is-closing')) return;
    if (!reducedMotion()) {
        dialog.classList.add('is-closing');
        await ended(animate(dialog, SHAPES.dialog, CLOSE), CLOSE.duration);
        if (!dialog.classList.contains('is-closing')) return; // opened again meanwhile
        dialog.classList.remove('is-closing');
    }
    dialog.close();
    clearStyles(dialog, ['opacity', 'transform']);
}

/** The photo just put in `img` comes in from the side the user is moving towards (1 next, -1 previous, 0 opening). */
export function slidePhoto(img, direction) {
    if (!img || reducedMotion()) return;
    const play = () => {
        const from = direction === 0 ? 'translateX(0px) scale(0.96)' : `translateX(${direction * 48}px) scale(1)`;
        img.style.opacity = 0;
        animate(img, { opacity: [0, 1], transform: [from, 'translateX(0px) scale(1)'] }, { duration: 0.24, ease: SETTLE });
    };
    if (img.complete) {
        play();
        return;
    }
    const src = img.src;
    img.addEventListener('load', () => { if (img.src === src) play(); }, { once: true });
}

/* ------------------------------------------------------------------ lists and the record form */

/** The first rows of a list that was just replaced settle into place. */
export function settleRows(part) {
    if (reducedMotion()) return;
    const rows = [...part.querySelectorAll('tbody > tr, ul > li, ol > li, .empty-state')].slice(0, 12);
    if (rows.length === 0) return;
    rows.forEach((row) => { row.style.opacity = 0; });
    const animation = animate(rows, { opacity: [0, 1], transform: ['translateY(8px)', 'translateY(0px)'] }, { duration: 0.2, delay: stagger(0.01), ease: 'easeOut' });
    ended(animation, 0.35).then(() => rows.forEach((row) => clearStyles(row, ['opacity', 'transform'])));
}

/** A small bounce that says "this just changed". */
export function bump(el) {
    if (!el || reducedMotion()) return;
    animate(el, { transform: ['scale(1)', 'scale(1.06)', 'scale(1)'] }, { duration: 0.3, ease: 'easeOut' });
}

export async function shrinkAway(el) {
    if (!el || reducedMotion()) return;
    await ended(animate(el, SHAPES.thumb, CLOSE), CLOSE.duration);
}

/* ------------------------------------------------------------------ dashboard */

const NUMBER = /\d[\d,]*(\.\d+)?/;

/** Counts a printed figure ("1,234", "123.5K", "₱1.23M") up from zero, keeping its format, and ends on the exact text. */
function countUp(el) {
    const text = el.textContent;
    const match = text.match(NUMBER);
    const target = match ? Number(match[0].replaceAll(',', '')) : 0;
    if (!target) return () => {};
    const digits = match[1] ? match[1].length - 1 : 0;
    const show = (value) => {
        el.textContent = text.replace(NUMBER, value.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits }));
    };
    const finish = () => { el.textContent = text; };
    show(0);
    const counting = animate(0, target, { duration: 0.8, ease: 'easeOut', onUpdate: show, onComplete: finish });
    return () => {
        counting.stop();
        finish();
    };
}

/**
 * Columns marked data-grow="up" and bars marked data-grow="right" grow once, when their chart is first on screen;
 * figures marked data-count count up. `motion-ready` on <html> ends the short wait set in app.css.
 */
export function playDashboard() {
    const root = document.documentElement;
    const bars = [...document.querySelectorAll('[data-grow]')];
    const figures = [...document.querySelectorAll('[data-count]')];
    if (reducedMotion() || bars.length + figures.length === 0) {
        root.classList.add('motion-ready');
        return;
    }

    const finishers = figures.map(countUp);
    const charts = new Map();
    bars.forEach((bar) => {
        const list = bar.closest('ul, ol');
        charts.set(list, [...(charts.get(list) ?? []), bar]);
    });
    charts.forEach((group, list) => {
        const axis = group[0].dataset.grow === 'up' ? 'scaleY' : 'scaleX';
        const reset = () => group.forEach((bar) => clearStyles(bar, ['transform']));
        let growing = null;
        group.forEach((bar) => { bar.style.transform = `${axis}(0)`; });
        const unwatch = inView(list, () => {
            unwatch();
            growing = animate(group, { transform: [`${axis}(0)`, `${axis}(1)`] }, { duration: 0.6, delay: stagger(0.05, { ease: 'easeOut' }), ease: SETTLE });
            ended(growing, 0.6 + 0.05 * group.length).then(reset);
        }, { amount: 0.2 });
        finishers.push(() => {
            unwatch();
            growing?.complete();
            reset();
        });
    });
    root.classList.add('motion-ready');
    // Paper gets the finished charts, whatever is still playing.
    window.addEventListener('beforeprint', () => finishers.splice(0).forEach((finish) => finish()));
}
