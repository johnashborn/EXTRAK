// EXTRACK landing page: the campus map (Leaflet from npm), and the page's motion (motion.dev).
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { animate, inView, scroll, stagger } from 'motion';

/** The campus map: the real Bohol from OpenStreetMap, fixed in place, one pin per campus town. */
function campusMap(el) {
    const map = L.map(el, {
        zoomControl: false, attributionControl: false, dragging: false, scrollWheelZoom: false, doubleClickZoom: false,
        boxZoom: false, keyboard: false, touchZoom: false, tap: false, zoomSnap: 0.25,
    });
    map.fitBounds([[9.53, 123.8], [10.05, 124.56]]);
    L.control.attribution({ position: 'bottomleft', prefix: false })
        .addAttribution('&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>').addTo(map);
    const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(map);
    // The drawing stays until the map has really loaded.
    tiles.once('load', () => {
        el.parentNode.classList.add('live');
        el.removeAttribute('aria-hidden');
        el.parentNode.querySelector('.campus-map')?.setAttribute('aria-hidden', 'true');
    });
    [['Main', 9.6476, 123.855, 'bottom'], ['Balilihan', 9.7553, 123.9703, 'top'], ['Bilar', 9.7095, 124.1083, 'top'],
        ['Calape', 9.8918, 123.8768, 'top'], ['Clarin', 9.9617, 124.0247, 'top'], ['Candijay', 9.8186, 124.4958, 'top']]
        .forEach(([name, lat, lng, side]) => {
            L.circleMarker([lat, lng], { radius: 7, weight: 2, className: 'campus-pin', fillOpacity: 1, interactive: false })
                .bindTooltip(name, { permanent: true, direction: side, offset: [0, side === 'top' ? -8 : 8], className: 'campus-label' })
                .addTo(map);
        });
}

const campus = document.getElementById('campus-live');
if (campus) campusMap(campus);

/**
 * The page's motion. The page is sent finished; the inline script in its <head> sets `lp-motion` (only when the
 * device allows motion), and landing.css keeps the animated parts hidden until this takes over. Each part plays once:
 * the hero on load, everything else as it scrolls into view. Printing shows everything at once.
 */
function playLanding() {
    const root = document.documentElement;
    if (!root.classList.contains('lp-motion')) return;

    const EASE = [0.22, 1, 0.36, 1];
    const RISE = { opacity: [0, 1], transform: ['translateY(22px)', 'translateY(0px)'] };
    const all = (selector, scope = document) => [...scope.querySelectorAll(selector)];
    const waiting = new Set();

    /** Hides the parts inline (so dropping the CSS hold changes nothing), then plays them when `when` says so. */
    const hold = (els) => {
        els.forEach((el) => { el.style.opacity = '0'; waiting.add(el); });
        return els;
    };
    const play = (els, keyframes, options) => {
        els.forEach((el) => waiting.delete(el));
        // Motion leaves the last frame as inline style; clearing it hands the elements back to the stylesheet.
        return animate(els, keyframes, { ease: EASE, ...options }).then(() => els.forEach((el) => {
            el.style.opacity = ''; el.style.transform = ''; el.style.clipPath = '';
        }));
    };
    // Plays once: the watch stops the first time the part comes into view.
    const onView = (el, run, amount = 0.25) => {
        const stop = inView(el, () => { stop(); run(); }, { amount });
    };

    // Hero: the words rise in turn, then the photo opens out of its frame.
    const words = hold(all('.hero .org, .hero h1, .hero-side > *'));
    const photo = document.querySelector('.hero-photo');
    const frame = document.querySelector('.hero-frame');
    hold([photo]);

    // Features: each photo wipes in from its own side, the words follow, then the example record pops up.
    const features = all('.feature').map((row, i) => ({
        row,
        img: hold(all('.feature-media > img', row)),
        words: hold(all('.feature-copy > *', row)),
        record: hold(all('.record', row)),
        fromRight: i % 2 === 1,
    }));
    const heads = all('.s-head').map((head) => ({ head, parts: hold([...head.children]) }));
    const gallery = document.querySelector('.gallery');
    const shots = hold(all('.shot'));
    const steps = hold(all('.steps li'));
    const map = hold(all('.campus-map-wrap'));
    const closing = document.querySelector('.closing');
    const closingParts = hold(all('.closing .row > *'));

    root.classList.add('lp-ready');

    play(words, RISE, { duration: 0.7, delay: stagger(0.08, { startDelay: 0.05 }) });
    play([photo], { opacity: [0, 1], transform: ['translateY(40px)', 'translateY(0px)'] }, { duration: 1, delay: 0.35 });
    if (frame) {
        animate(frame, { clipPath: ['inset(7% 4% round 20px)', 'inset(0% 0% round 20px)'] }, { duration: 1.2, delay: 0.35, ease: EASE })
            .then(() => { frame.style.clipPath = ''; });
        // While the photo scrolls past, the picture drifts a little inside its frame.
        const img = frame.querySelector('img');
        img.style.scale = '1.08';
        scroll(animate(img, { transform: ['translateY(-3%)', 'translateY(3%)'] }, { ease: 'linear' }), {
            target: frame, offset: ['start end', 'end start'],
        });
    }

    heads.forEach(({ head, parts }) => onView(head, () => play(parts, RISE, { duration: 0.7, delay: stagger(0.1) })));
    features.forEach(({ row, img, words: copy, record, fromRight }) => onView(row, () => {
        play(img, {
            opacity: [0, 1],
            clipPath: [fromRight ? 'inset(0% 0% 0% 100% round 18px)' : 'inset(0% 100% 0% 0% round 18px)', 'inset(0% 0% 0% 0% round 18px)'],
        }, { duration: 1 });
        play(copy, RISE, { duration: 0.7, delay: stagger(0.1, { startDelay: 0.25 }) });
        play(record, { opacity: [0, 1], transform: ['translateY(24px) scale(0.94)', 'translateY(0px) scale(1)'] },
            { type: 'spring', visualDuration: 0.5, bounce: 0.3, delay: 0.7 });
    }, 0.3));
    if (gallery) {
        onView(gallery, () => play(shots, { opacity: [0, 1], transform: ['translateY(28px) scale(0.97)', 'translateY(0px) scale(1)'] },
            { duration: 0.8, delay: stagger(0.09) }), 0.15);
    }
    const stepList = document.querySelector('.steps');
    if (stepList) onView(stepList, () => play(steps, RISE, { duration: 0.6, delay: stagger(0.12) }), 0.3);
    map.forEach((el) => onView(el, () => play([el], { opacity: [0, 1], transform: ['scale(0.97)', 'scale(1)'] }, { duration: 0.9 })));
    if (closing) {
        onView(closing, () => {
            play(closingParts, RISE, { duration: 0.7, delay: stagger(0.12) });
            const bg = closing.querySelector('img');
            if (bg) animate(bg, { transform: ['scale(1.12)', 'scale(1)'] }, { duration: 1.8, ease: EASE });
        }, 0.4);
    }

    // Paper gets the whole page, whatever has not played yet.
    window.addEventListener('beforeprint', () => waiting.forEach((el) => { el.style.opacity = ''; el.style.transform = ''; }));
}

playLanding();
