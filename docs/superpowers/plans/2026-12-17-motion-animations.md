# Interface animations Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Animate the dashboard, lists, dialogs, menus, toasts and record form with Motion.

**Architecture:** One module, `resources/js/motion.js`, owns timings and the reduced-motion check. Blade marks what moves; `app.js` calls the module. The HTML from the server is always the finished state.

**Tech Stack:** Motion 14, Alpine 3, Blade, plain CSS.

**Spec:** docs/superpowers/specs/2026-12-17-motion-animations-design.md

## Global Constraints

- Interface animations about 0.3 s or less; dashboard under 1 s in total.
- Reduced motion: nothing moves, every state change is immediate.
- Real numbers and sizes are in the HTML; a CSS fail-safe shows them after 1.5 s if the script never runs.
- No new packages. The user makes the commits; nothing is committed or staged by the agent.

## Review Focus

- Menu clicked open and shut quickly: ends in the state last asked for, never stuck invisible.
- Saving the record straight after removing a photo: the removed photo is not sent.
- Script blocked or failed: dashboard figures still show.
- Closing the photo viewer: the photo stays visible while it fades, and focus returns to the thumbnail.
- Printing the dashboard mid-animation: full bars and true totals.

### Task 1: Module and dashboard

**Files:** create `resources/js/motion.js`; modify `resources/js/app.js`, `resources/css/app.css`, `dashboard/_totals`, `_campus-chart`, `_categories`, `_departments`; test `tests/Feature/DashboardTest.php`.

**Produces:** `reducedMotion(): boolean`, `playDashboard(): void`, `settleRows(parts: Iterable<Element>): void`, `openDialog(el)`, `closeDialog(el)`, `slidePhoto(img, direction)`, `bump(el)`, `shrinkAway(el): Promise<void>`, `registerMotion(Alpine)`.

- [x] Failing test `test_dashboard_marks_its_figures_for_motion_and_still_prints_the_real_values`: the page has `data-count` around the real total, `data-grow="up"` on a bar with `style="height: 100%"`, `data-grow="right"` on a bar with `style="width: 100%"`.
- [x] Add the marks, the module and the CSS fail-safe; test passes.

### Task 2: Lists, menus, toasts, dialogs, photo viewer

**Files:** `app.js`, `app.css`, the three header popovers, `toast.blade.php`, `services/show.blade.php`.

- [x] `x-motion.pop`, `.toast`, `.fade`, `.unfold` (with `.appear` to animate on arrival) replace `x-transition` on popovers and toasts.
- [x] `liveFilters` calls `settleRows`; dialogs use `openDialog` / `closeDialog`, Escape included; the gallery keeps the last photo while closing.

### Task 3: Record form

**Files:** `app.js`, `_step-files.blade.php`, `_step-report.blade.php`.

- [x] Scan box uses `x-motion.unfold`; a rise in `pages` calls `bump`; thumbnails use `x-motion.pop.appear`; a removed photo leaves the file input at once, then shrinks.

### Verification

- [x] `npm run build`; `vendor/bin/phpunit` all pass.
- [x] Edge walk on the scratch copy: each animation sampled mid-way and at its end, every Review Focus line, reduced motion, 390px, no page problems.
- [x] `docs/spec.md` change-log line.
