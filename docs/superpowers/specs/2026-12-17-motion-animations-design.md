# Interface animations with Motion: design

**Approved:** 2026-12-17 by the user ("sounds right, run with it").

## Why

The system should feel more alive, especially at the defense, and the BISU standard (spec section 1.4, 7j) asks for the motion.dev library. Until now Motion only ran the button spinner and the page-load line.

## What moves

- **Dashboard:** campus columns grow up from the baseline one after another; department and category bars fill from the left; the totals count up once.
- **Repository, map and activity lists:** after a search or filter, the new rows settle in softly.
- **Photo viewer and delete box:** open and close smoothly; photos slide in from the side you are moving towards.
- **Add record form:** the phone scan panel unfolds and folds; the page count gives a small bounce when a page arrives; new photo thumbnails pop in and removed ones shrink away.
- **Header menus, notifications and toasts:** one shared, quick, springy open and close.
- **Landing page:** unchanged. The gate drawing is its one moment.

## Rules

- Interface animations stay around 0.3 s or less, dashboard charts under 1 s. Nothing has to finish before the user can click.
- The server always prints the real numbers and bar sizes. If the script fails or never loads, they show anyway.
- With "reduce motion" on, nothing here moves. Printed pages never show a half-finished state.
- No fade-in on scroll.

## Approaches

1. **Motion for all of it, through one small module (chosen).** One place for timings, works with Alpine's own show/hide, meets the BISU standard.
2. CSS only. Lighter, but it cannot easily count numbers or be interrupted halfway, and does not use the required library.
3. Full page transitions. Striking, but every click would wait for them.

## Decided how

- `resources/js/motion.js` holds every timing. It reads the `data-grow` and `data-count` marks on the dashboard and adds an Alpine directive, `x-motion`, that `x-show` uses.
- No new package: Motion 14 is already installed. No database or storage change.
- `docs/spec.md` gets a change-log line.
