# School years, targets and campus tracking Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The University President sets school years and divides a university target among campuses; each campus's Extension Director divides the campus target among departments; everyone sees progress on dashboards and on new Campuses pages.

**Architecture:** Two new tables (`school_years`, `targets`) with Eloquent models. Saving goes through Actions (thin controllers, Form Requests). Progress is never stored: a `TargetProgress` service counts published records by `end_date` inside a school year's dates. Tracking pages reuse the dashboard partials. Repository, map and export learn a `school_year` filter (and the repository a `month` filter) shown as removable chips.

**Tech Stack:** Laravel 13, PHP 8.5, Blade + Alpine, plain CSS (`resources/css/app.css`, tokens in `tokens.css`), PHPUnit on in-memory SQLite, `node --test` for JS.

**Spec:** `docs/spec.md` sections 2, 6.1 item 7, 6.2 item 6, 6.3, 6.4, 6.5 (Targets and Department targets), 10. Design: `docs/superpowers/specs/2026-12-26-targets-and-campus-tracking-design.md`. Read both.

## Global Constraints

- The user makes every commit in GitHub Desktop. Never `git add` or `git commit`. Each task ends with "stop and report"; the next task starts only when the user says so.
- Never run migrations or seeders on the dev MySQL database (`Extract`, port 3306), and never touch the project's `storage/`, without asking the user first. Tests use in-memory SQLite (`phpunit.xml`).
- Server tests: `php vendor/bin/phpunit` (never `php artisan test`). JS tests: `npm test`. Build: `npm run build`.
- Pint only on single changed PHP files: `vendor/bin/pint --test <file>` (never a directory, never `config/extrack.php`).
- New files use LF line endings. Keep each existing file's own line endings (CRLF files include `layouts/app.blade.php`, `app.js`, `_totals.blade.php`, `icon.blade.php`).
- Eloquent only, no raw SQL strings. Business logic in Actions/Services; controllers thin; validation in Form Requests; checks in policies/abilities read from `config('extrack.permissions')`, never role names in views.
- A school year's name is "SY 2026–2027" (en dash U+2013), from the start date's year.
- Progress line copy, exact: "7 of 20 services completed, 13 to go"; met: "22 of 20 services completed. Target met."; none: "No target set for this school year". No school year: "No school year set yet".
- A target is a whole number 0 to 9,999 (university target 1 to 9,999); blank means no target. Mismatches warn, never block.
- Quiet threshold: `config('extrack.tracking.quiet_days')`, default 60.
- Every page works in light and dark theme and at 390 px wide; respects reduced motion.

## Review Focus

1. A record ending exactly on a school year's first or last day counts in that school year and no other (Task 1 boundary test, Task 3 count test).
2. Today falls before the first school year, or after the newest one's end: no "current" school year, and every page says "No school year set yet" instead of erroring (Task 1, Task 6, Task 7 tests).
3. A campus user changes the campus id or department id in a tracking or department-targets URL to another campus's: 404 for pages, 403 for saves; a department of another campus under `/campuses/{campus}/departments/{department}` is a 404 (Task 5, Task 6 tests).
4. A department is hidden after it was given a target: its number still shows on the form so it can be cleared, and its progress still shows on the campus page (Task 5 test).
5. Two school years starting in the same calendar year, or a start date changed onto another year's: rejected with a field error, nothing saved (Task 1 test).

---

### Task 1: School years and the Targets page shell

**Files:**

- Create: `database/migrations/2026_12_26_000001_create_school_years_and_targets.php` (both tables; `targets` used from Task 2)
- Create: `app/Models/SchoolYear.php`, `app/Models/Target.php`, `database/factories/SchoolYearFactory.php`
- Create: `app/Actions/Targets/AddSchoolYear.php`, `ChangeSchoolYearStart.php`, `RemoveSchoolYear.php`
- Create: `app/Http/Requests/SchoolYearRequest.php`, `app/Http/Controllers/TargetController.php`, `app/Http/Controllers/SchoolYearController.php`
- Create: `resources/views/targets/index.blade.php`
- Modify: `config/extrack.php` (abilities, `tracking.quiet_days`), `app/Providers/AppServiceProvider.php` (add `manage_targets` to the ability loop), `routes/web.php`, `app/View/Components/Shell/Sidebar.php` (Targets link, icon `target` or an existing one, group Administration, ability `manage_targets`), `app/Services/ActivityPresenter.php`, `resources/views/components/icon.blade.php` (only if a new icon is needed)
- Test: `tests/Feature/SchoolYearTest.php`

**Interfaces:**

- Produces:
  - Tables: `school_years(id, starts_on date unique, timestamps)`; `targets(id, school_year_id FK restrict, campus_id nullable FK cascade, department_id nullable FK cascade, services_target unsigned smallint, set_by nullable FK users nullOnDelete, timestamps)`, index on (`school_year_id`, `campus_id`, `department_id`).
  - `config('extrack.permissions')`: `manage_targets => ['president']`, `manage_department_targets => ['extension_director']`, `view_tracking => [all four roles]`; `config('extrack.tracking.quiet_days') => 60`.
  - `SchoolYear` (cast `starts_on` => `immutable_date`): `name(): string`; `endsOn(): CarbonImmutable` (day before the next start, or start + 1 year − 1 day); `contains(CarbonInterface $date): bool`; `months(): list<string>` (`Y-m` from start month to end month); `hasTargets(): bool`; `targets(): HasMany`; `static current(?CarbonInterface $today = null): ?SchoolYear`; `static containing(CarbonInterface $date): ?SchoolYear`; `static newestFirst(): Collection<int, SchoolYear>`; `static resolve(mixed $requestedId): ?SchoolYear` (the id if it exists, else current, else newest, else null).
  - `Target` (fillable `school_year_id, campus_id, department_id, services_target, set_by`), relations `schoolYear`, `campus`, `department`.
  - `AddSchoolYear::handle(User $by, CarbonImmutable $startsOn): SchoolYear` logs `school_year_added` (`['name' => …, 'starts_on' => 'Y-m-d']`).
  - `ChangeSchoolYearStart::handle(User $by, SchoolYear $year, CarbonImmutable $startsOn): SchoolYear` logs `school_year_changed` (`from`, `to` dates) only when changed.
  - `RemoveSchoolYear::handle(User $by, SchoolYear $year): void` throws `ValidationException` (`starts_on` => "This school year has targets, so it cannot be removed.") when `hasTargets()`; logs `school_year_removed` with the name.
  - Routes: `GET /targets` `targets.index` (`?school_year=`); `POST /school_years` `school_years.store`; `PATCH /school_years/{schoolYear}` `school_years.update`; `DELETE /school_years/{schoolYear}` `school_years.destroy`. All `can:manage_targets`.

- [ ] **Step 1: Write the failing tests** in `SchoolYearTest` (dates via `$this->travelTo()`):
  - `test_name_and_end_follow_the_next_start`: years starting 2025-08-04 and 2026-08-11 → first `name()` is "SY 2025–2026", `endsOn()` 2026-08-10; second ends 2027-08-10.
  - `test_a_date_belongs_to_exactly_one_school_year`: 2026-08-10 in the first only, 2026-08-11 in the second only.
  - `test_current_is_null_before_the_first_and_after_the_newest_end`: travel to 2025-08-03 → null; 2027-08-11 → null; 2026-12-26 → the second.
  - `test_president_adds_changes_and_removes_a_school_year` (each logged, redirect to `targets.index` with the year selected).
  - `test_two_school_years_cannot_start_in_the_same_calendar_year`: adding 2026-01-05 when 2026-08-11 exists → `assertSessionHasErrors('starts_on')`, count unchanged; same for changing a start onto another's year.
  - `test_a_school_year_with_targets_cannot_be_removed`.
  - `test_only_the_president_can_open_or_change_targets`: the other three roles get 403 on `targets.index` and on store; the sidebar shows "Targets" only to the President.
  - `test_targets_page_without_school_years_says_so`: sees "No school year set yet" and the add form.

- [ ] **Step 2: Run** `php vendor/bin/phpunit --filter SchoolYearTest` → fails (missing classes/routes).

- [ ] **Step 3: Implement** the migration, models, actions, `SchoolYearRequest` (`starts_on`: required, date, after_or_equal 2000-01-01, before 2101-01-01, plus a closure rule rejecting another row with the same `YEAR(starts_on)`; compare via Eloquent `whereYear`, ignoring the year being changed), controllers, routes, config, sidebar link, presenter sentences ("Added SY 2026–2027, starting 11 Aug 2026." / "Moved the start from 4 Aug 2025 to 11 Aug 2025." / "Removed SY 2026–2027.") and the page's school-years table (name, "current" chip, start, ends, Change start (inline date form), Remove (only without targets, else "Has targets")), with a school-year picker form at the top (`?school_year=`) that Task 2 fills in below.

- [ ] **Step 4: Run** `php vendor/bin/phpunit --filter SchoolYearTest` → PASS; then the full suite `php vendor/bin/phpunit` → all pass; pint each new/changed PHP file.

- [ ] **Step 5: Stop and report** to the user for "done commit" (new migration: tell the user it needs `php artisan migrate` on their database and ask before running it).

---

### Task 2: University and campus targets

**Files:**

- Create: `app/Actions/Targets/SaveCampusTargets.php`, `app/Http/Requests/SaveCampusTargetsRequest.php`, `app/Notifications/TargetChanged.php`, `resources/js/even-split.js`, `tests/js/even-split.test.js`
- Modify: `app/Http/Controllers/TargetController.php` (add `update`), `routes/web.php` (`PUT /targets/{schoolYear}` `targets.update`, `can:manage_targets`), `resources/views/targets/index.blade.php`, `resources/js/app.js` (register the Alpine component), `resources/css/app.css`, `app/Services/ActivityPresenter.php`
- Test: `tests/Feature/CampusTargetsTest.php`

**Interfaces:**

- Consumes: `SchoolYear`, `Target`, abilities from Task 1.
- Produces:
  - `evenSplit(total: number, count: number): number[]` (ES module export): `floor(total / count)` each, the remainder adding 1 to the first entries; `count` 0 → `[]`.
  - Alpine component `targetSplit({ total, shares })` exposing `unassigned` (total − sum of filled shares), `mismatch` (boolean), `split()`; used by both target forms (Task 5 reuses it).
  - `SaveCampusTargets::handle(User $by, SchoolYear $year, int $universityTarget, array $shares): void` where `$shares` is `array<int $campusId, ?int>`; upserts the university row (`campus_id` null, `department_id` null) and one row per campus with a number; deletes campus rows left blank; logs `target_set` on each changed row with `['school_year' => name, 'campus' => name|null, 'from' => ?int, 'to' => ?int]`; notifies the active users of each campus whose share changed via `TargetChanged` (database channel, `message` "Your campus's target for SY 2026–2027 is now 17 services." or "…no longer has a target.", `url` the campus tracking page path — use `url('/campuses/'.$id)` until Task 6 adds the route name).
  - Request fields: `university` (required int 1–9999), `shares` (array keyed by campus id; each nullable int 0–9999; keys must be existing campus ids).

- [ ] **Step 1: Write the failing tests.**
  - `tests/js/even-split.test.js`: `evenSplit(120, 7)` → `[18,17,17,17,17,17,17]`; `evenSplit(5, 0)` → `[]`; `evenSplit(0, 3)` → `[0,0,0]`.
  - `CampusTargetsTest`: `test_president_sets_university_and_campus_targets` (rows exist, `set_by` set); `test_a_mismatch_is_saved_with_a_warning` (shares sum 119 of 120 → saved, page shows "Unassigned: 1" and the warning text "The campus shares add up to 119, 1 less than the university target."); `test_blank_share_removes_that_campus_target`; `test_changes_are_logged_and_only_changed_campuses_notified` (save twice, second time changing one campus → one new `target_set` log, one notification per active user of that campus, none for an inactive user or other campuses); `test_invalid_numbers_are_rejected` (−1, 10000, "abc", unknown campus id → errors, nothing saved); `test_other_roles_cannot_save` (403).

- [ ] **Step 2: Run** `npm test` and `php vendor/bin/phpunit --filter CampusTargetsTest` → both fail.

- [ ] **Step 3: Implement.** The form lists every campus by name with its number box and "done N" (the count comes from Task 3; until then render the box only, and add "done N" in Task 3). Server-rendered "Unassigned" and warning so they show without JS; Alpine keeps them live while typing.

- [ ] **Step 4: Run** `npm test`, the filter, then the full suite → all pass; `npm run build` succeeds; pint changed PHP files.

- [ ] **Step 5: Stop and report.**

---

### Task 3: Progress figures

**Files:**

- Create: `app/Services/TargetProgress.php`, `app/Services/Progress.php`
- Modify: `resources/views/targets/index.blade.php` ("done N" next to each campus box)
- Test: `tests/Feature/TargetProgressTest.php`

**Interfaces:**

- Consumes: `SchoolYear`, `Target`.
- Produces:
  - `final readonly class Progress(int $done, ?int $target, bool $behind, bool $quiet)` with `left(): int` (never below 0), `met(): bool`, `percent(): int` (0–100, capped; 0 without target), `line(): string` (the exact copy in Global Constraints).
  - `TargetProgress::university(SchoolYear $y): Progress`; `campuses(SchoolYear $y): array<int $campusId, Progress>` (every campus, one query for counts); `campus(SchoolYear $y, Campus $c): Progress`; `departments(SchoolYear $y, Campus $c): array<int|string $departmentId, Progress>` (visible departments, hidden ones with a target or records, `''` for Unassigned without target); `department(SchoolYear $y, Department $d): Progress`; `latestEnd(SchoolYear $y, Campus $c, ?Department $d = null): ?CarbonImmutable`.
  - Rules: counts published records with `end_date` between `starts_on` and `endsOn()` inclusive. Behind: target set and (current school year: `done < floor(target × elapsedDays / totalDays)`; finished school year: `done < target`; future: false). Quiet: current school year only, and no published record of that scope with `end_date` in the last `quiet_days` days up to today. `TargetProgress` is a scoped singleton or keeps a per-instance cache so pages do not repeat queries.

- [ ] **Step 1: Write the failing tests** (travel to fixed dates; records via `completeService`):
  - `test_counts_only_published_records_inside_the_school_year` (draft, soft-deleted, day-before-start, day-after-end excluded; first and last day included).
  - `test_line_copy` for 7/20, 22/20, no target.
  - `test_behind_pace_in_the_current_year`: SY 2026-08-11 → 2027-08-10 (365 days), today 2027-02-09 (182 days elapsed), target 20 → expected floor(20 × 182 / 365) = 9: 9 done is not behind, 8 done is behind. Elapsed days = `starts_on->diffInDays(today)`; total days = `starts_on->diffInDays(endsOn()) + 1`.
  - `test_behind_in_a_finished_year_means_target_not_met` and `test_never_behind_without_a_target`.
  - `test_quiet_after_sixty_days_without_a_completed_service` (last end 61 days ago → quiet; 59 → not; past school year → never quiet).
  - `test_department_progress_and_unassigned` (department target 5 with 3 done → "3 of 5 …"; a record with no department counts for the campus only).

- [ ] **Step 2: Run** `php vendor/bin/phpunit --filter TargetProgressTest` → fails.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the filter, then the full suite → pass; pint.
- [ ] **Step 5: Stop and report.**

---

### Task 4: School-year and month filters on the repository, map and export

**Files:**

- Modify: `app/Http/Requests/RepositoryFiltersRequest.php`, `app/Services/RepositoryQuery.php`, `app/Http/Controllers/ServiceController.php` (`linkFilters`), `app/Http/Requests/MapFiltersRequest.php`, `app/Services/MapPins.php`, `resources/views/map/index.blade.php` (chip + hidden input), `resources/js/map.js` (only if it rebuilds the query string without unknown keys), `app/Services/ReportExport.php` (`period()`)
- Test: `tests/Feature/SchoolYearFilterTest.php`

**Interfaces:**

- Produces: query params `school_year` (existing `school_years.id`) and `month` (`regex:/^\d{4}-(0[1-9]|1[0-2])$/`). `RepositoryQuery::apply` and `MapPins` filter `end_date` between the school year's start and `endsOn()`, and `month` to that calendar month. Repository chips: "SY 2026–2027" and "Month: Feb 2027". Export period label: the school year name, or "Feb 2027".

- [ ] **Step 1: Write the failing tests:** repository with `school_year` lists only records inside it and shows the chip with a remove link; `month` likewise; an unknown `school_year` id redirects back with errors; map data with `school_year` returns only those pins; consolidated export with `school_year` shows "SY 2026–2027" as its period.
- [ ] **Step 2: Run** the filter → fails.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the filter, `npm test`, the full suite → pass; pint.
- [ ] **Step 5: Stop and report.**

---

### Task 5: Department targets (Extension Director)

**Files:**

- Create: `app/Actions/Targets/SaveDepartmentTargets.php`, `app/Http/Requests/SaveDepartmentTargetsRequest.php`, `app/Http/Controllers/DepartmentTargetController.php`, `app/Policies/CampusPolicy.php`, `resources/views/targets/departments.blade.php`
- Modify: `routes/web.php`, `app/Notifications/TargetChanged.php` (reuse for departments), `app/Services/ActivityPresenter.php`
- Test: `tests/Feature/DepartmentTargetsTest.php`

**Interfaces:**

- Consumes: `targetSplit` Alpine component (Task 2), `TargetProgress::departments` (Task 3).
- Produces:
  - `CampusPolicy::track(User $u, Campus $c): bool` — `view_tracking` and (President, or `$u->campus_id === $c->id`). `CampusPolicy::divideTarget(User $u, Campus $c): bool` — `manage_department_targets` and own campus.
  - Routes: `GET /campuses/{campus}/targets` `department_targets.edit` (`?school_year=`), `PUT /campuses/{campus}/targets/{schoolYear}` `department_targets.update`. A user failing `track` gets 404 on the GET; failing `divideTarget` gets 403 on the PUT (and the GET shows the numbers read-only to the President and Campus Director of that campus).
  - `SaveDepartmentTargets::handle(User $by, SchoolYear $y, Campus $c, array $shares): void` with `array<int $departmentId, ?int>`; department ids must belong to `$c` (validated in the request); logs `department_target_set` (`school_year`, `campus`, `department` code, `from`, `to`); notifies that department's active Department Uploaders ("CCIS's target for SY 2026–2027 is now 5 services.").

- [ ] **Step 1: Write the failing tests:** `test_extension_director_divides_the_campus_target`; `test_form_is_closed_until_the_president_sets_the_campus_share` (shows "The University President has not set Balilihan's target for SY 2026–2027 yet."); `test_mismatch_warns_and_still_saves`; `test_another_campus_extension_director_is_refused` (404 GET, 403 PUT); `test_department_uploader_and_campus_director_cannot_save` (403); `test_department_of_another_campus_is_rejected` (validation error, nothing saved); `test_hidden_department_with_a_target_still_shows_and_can_be_cleared`; `test_only_that_department_uploaders_are_notified`; `test_changing_the_campus_share_keeps_department_numbers` (President re-saves; department rows unchanged; page shows the mismatch warning).
- [ ] **Step 2: Run** → fails.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the filter, full suite → pass; pint.
- [ ] **Step 5: Stop and report.**

---

### Task 6: Campuses pages (overview, campus, department)

**Files:**

- Create: `app/Http/Controllers/TrackingController.php`, `resources/views/tracking/index.blade.php`, `campus.blade.php`, `department.blade.php`, `_progress.blade.php` (line + bar + tags), `_months.blade.php` (CSS bars + table), `_school-year.blade.php` (picker)
- Modify: `routes/web.php`, `app/View/Components/Shell/Sidebar.php` ("Campuses" link, ability `view_tracking`; for campus-bound users its URL is their own campus page), `app/Services/DashboardStats.php` (add range-based variants rather than changing the year ones), `resources/views/dashboard/_departments.blade.php` (optional `$rowUrl` closure and `$progress` map, defaults unchanged), `app/Notifications/TargetChanged.php` (switch to `route('tracking.campus', …, false)`), `resources/css/app.css`
- Test: `tests/Feature/TrackingTest.php`

**Interfaces:**

- Consumes: `TargetProgress`, `SchoolYear::resolve`, `CampusPolicy::track`, the `school_year`/`month` filters (Task 4).
- Produces:
  - Routes (all `?school_year=`): `GET /campuses` `tracking.index` (President; campus-bound users redirect to their campus page); `GET /campuses/{campus}` `tracking.campus`; `GET /campuses/{campus}/departments/{department}` `tracking.department` with `->scopeBindings()` so a department of another campus is a 404.
  - `DashboardStats::forRange(CarbonInterface $from, CarbonInterface $to, ?Campus $campus = null, ?Department $department = null): array` (same keys as `forYear`, `recent` limited by a parameter, ordered by `end_date` desc); `byDepartmentInRange(...)`; `monthly(SchoolYear $y, Campus $c, ?Department $d = null): array<string $ym, int>` covering every month of `months()`.
  - Overview row: campus name (link), latest completed (title, department code, "ended 4 Dec 2026") or "Nothing completed in the last 60 days", progress line and bar, people reached, drafts count, tags "Behind pace" / "Quiet". Footer: university totals and target.
  - Campus page sections in the design's order (the "Barangays served" figure opens the Map page with `campus_id` and `school_year`); department page as the design says (20 per page, newest first).

- [ ] **Step 1: Write the failing tests:** overview lists every campus with progress and tags; campus-bound user opening `/campuses` lands on their campus; campus user opening another campus → 404; department of another campus in the URL → 404; campus page numbers link with `school_year` (assert an `href` containing `school_year=`); month table has one row per school-year month with the right counts; drafts appear only as a count (a draft's title is not in the HTML); "No school year set yet" when none exists; past school year via picker shows no "Quiet".
- [ ] **Step 2: Run** → fails.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the filter, full suite, `npm run build` → pass; pint.
- [ ] **Step 5: Stop and report.**

---

### Task 7: Dashboard target cards

**Files:**

- Create: `resources/views/dashboard/_target.blade.php` (campus card), `resources/views/dashboard/_targets-panel.blade.php` (President)
- Modify: `app/Http/Controllers/DashboardController.php`, `resources/views/dashboard/campus.blade.php`, `president.blade.php`, `_campus-table.blade.php` (campus name links to `tracking.campus`), `resources/css/app.css`
- Test: `tests/Feature/DashboardTargetsTest.php`

**Interfaces:**

- Consumes: `TargetProgress`, `SchoolYear::current()`, routes from Tasks 5–6.
- Produces: campus card above the drafts with the school year's name, progress line, bar, "Open campus page"; a Department Uploader also gets their department's line; an Extension Director gets "Divide among departments". President panel after the totals: university line, one row per campus with bar and tags, each opening the campus page; with no targets: "No targets set for SY 2026–2027" and a "Set targets" button; with no school year: "No school year set yet" and a link to `targets.index`.

- [ ] **Step 1: Write the failing tests** for each role's card (exact copy), the uploader's department line, the Extension Director's link, the President's panel and both empty states, and that the dashboard's calendar-year picker does not change the card's school year.
- [ ] **Step 2: Run** → fails.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the filter and full suite → pass; screenshot the dashboards and Campuses pages in light and dark at 1440 and 390 with the browser harness and look at them; pint.
- [ ] **Step 5: Stop and report.**

---

### Task 8: Demo data and docs

**Files:**

- Modify: `database/seeders/DemoSeeder.php`, `tests/Feature/DemoSeederTest.php`, `README.md` (a line on setting school years and targets), `docs/spec.md` (change-log row "built")

**Interfaces:**

- Produces: demo school years starting 2025-08-04 and 2026-08-11; university and campus targets for both; department targets for every campus in SY 2026–2027, adding up to the campus share.

- [ ] **Step 1: Write the failing test** in `DemoSeederTest`: after seeding, two school years exist, every campus has a target in each, and each campus's department targets in SY 2026–2027 add up to its share.
- [ ] **Step 2: Run** → fails.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the full suite and `npm test` → pass; pint.
- [ ] **Step 5: Stop and report**, and ask the user before running `php artisan migrate` and re-seeding the demo data on their database.
