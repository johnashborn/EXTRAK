# School years, targets and campus tracking: design

Date: 2026-12-26. Implements spec sections 6.1 item 7, 6.2 item 6, 6.3, 6.4 and the Targets half of 6.5 (`docs/spec.md`). Analytics (the rest of 6.5) is a later piece of work.

## Why

The University President wants to tell each campus how many extension services it must complete in a school year, and to see at a glance which campuses are keeping up and which have gone quiet, without opening every campus's records. Each campus wants to know its number and how far along it is.

## Goals

- The President sets school years (by start date) and, for each one, a university target split among the campuses.
- Each campus's Extension Director divides the campus's target among its departments.
- Every campus user sees their campus's target and progress on the dashboard; a Department Uploader also sees their department's.
- A "Campuses" area: an overview of all campuses (President), a page per campus and a page per department, all by school year.
- Every number opens the records behind it.

## Non-goals

- Analytics charts (target against actual per department, month-on-month, sectors, places not reached, spending). Later.
- Targets per category (still open with BISU, spec question 22).
- Targets on people reached or money.
- Changing the dashboards' own calendar-year picker. The dashboards keep calendar years; the target card always shows the current school year and says so.

## Anti-goals

- A target must never block anyone from saving or publishing a record.
- The President never sees a draft's contents through tracking: only how many drafts a campus has.
- A campus user must never reach another campus's tracking page (a 404, as with other campuses' drafts).

## Approaches considered

### School-year dates

1. **The President enters each school year's start date; it ends the day before the next one starts (picked).** No gaps or overlaps, one field to fill in, every record falls in exactly one school year.
2. A start month in the config file. Rejected: the user wants the President to set it, without IT.
3. A start and an end date per school year. Rejected: gaps and overlaps need rules and error messages, and a record ending in a gap would count towards nothing.

### Where tracking lives

1. **Its own "Campuses" pages in the sidebar (picked).** The dashboards stay as they are; the President's campus table links each row to its campus page.
2. Inside the dashboards. Rejected: the President's dashboard is already long and would repeat the campus table.

**Progress figures**: worked out from the records each time a page opens (picked), never stored, so a changed start date or an edited end date is reflected at once. The numbers are small (hundreds of records a year).

## The parts as decided

### Who does what

| | President | Extension Director, Department Uploader, Campus Director |
|---|---|---|
| School years, university and campus targets | Add, change, remove | See own campus's target only |
| Department targets | See them | Extension Director: sets them for own campus. Others: see them (a Department Uploader's dashboard shows their own department's) |
| Campuses overview | Yes | No: the sidebar link goes straight to their own campus page |
| A campus page, a department page | Every campus | Own campus only; another campus is a 404 |

Three new abilities in `config/extrack.php`: `manage_targets` (president), `manage_department_targets` (extension_director, own campus only) and `view_tracking` (all four roles). Checks live in a policy, as elsewhere.

### School years

- Table `school_years`: `id`, `starts_on` (date), timestamps. One school year per start year: two cannot start in the same calendar year, so names never clash.
- Name: "SY 2026–2027" from the start year (en dash).
- End: the day before the next school year's start; the newest ends one year after its start, less a day.
- Start dates must fall between 2000 and 2100.
- Changing a start date is logged (`school_year_changed`, old and new date). Adding is logged (`school_year_added`). Removing is allowed only while it has no targets (otherwise the button is replaced by a note), and is logged (`school_year_removed`).
- The current school year is the one today falls in. None: dashboards show "No school year set yet"; the President's card links to the Targets page.

### Targets page (`/targets`, President only, sidebar group "Administration")

```text
Targets                                            [ SY 2026–2027 v ]

School years                                  Start          Ends
  SY 2026–2027  (current)                     11 Aug 2026    10 Aug 2027   [Change start] [Remove]
  SY 2025–2026                                 4 Aug 2025    10 Aug 2026   [Change start]
  [ Add a school year: start date [____] (Add) ]

SY 2026–2027 target
  University target   [ 120 ] services
  Campus shares                          [Split evenly]
    Balilihan   [ 17 ]   done 5
    Bilar       [ 17 ]   done 9
    ...
  Unassigned: 1        ⚠ The campus shares add up to 119, one less than the university target.
                                                            [Save targets]
```

- University target: a whole number 1 to 9,999, required to save.
- A campus share: a whole number 0 to 9,999, or blank for "no target".
- "Split evenly" (Alpine, before saving): divides the university target by the number of campuses; the remainder goes one each to the first campuses by name. It only fills the boxes; nothing is saved until "Save targets".
- The "Unassigned" figure and the warning update live as numbers are typed, and are shown again after saving. Saving is never blocked by a mismatch.
- Saving writes one row per campus with a number and deletes rows left blank. Each changed number is logged (`target_set`, with the campus, school year, old and new number). Each campus whose share changed gets an in-app notification for its active users: "Your campus's target for SY 2026–2027 is now 17 services." (database channel, like `RecordPublished`).
- Table `targets`: `id`, `school_year_id` (restrict delete), `campus_id` (null = the university target), `department_id` (null except for a department target), `services_target`, `set_by`, timestamps. One row per school year, campus and department, enforced in the save actions (MySQL allows repeated nulls in a unique index).

### Department targets (`/campuses/{campus}/targets`, the campus's Extension Director)

Reached from the campus page and from the Extension Director's dashboard card ("Divide among departments"). School-year picker, default current.

```text
SY 2026–2027: Bilar campus target 17 services          (set by the University President)
  Department shares                                    [Split evenly]
    CCIS   [ 5 ]   done 3
    CTE    [ 4 ]   done 2
    ...
  Unassigned: 0
                                                       [Save department targets]
```

- Only when the President has set the campus's share for that school year; otherwise "The University President has not set Bilar's target for SY 2026–2027 yet." and no form.
- One box per visible department of the campus (hidden departments get none). Same rules as the campus split: whole numbers 0 to 9,999 or blank, "Split evenly" with the remainder going one each to the first departments by code, live "Unassigned" and a mismatch warning that never blocks the save.
- If the President later changes the campus share, department numbers are kept; the mismatch warning shows on this page and on the campus page until it is divided again.
- Each changed number is logged (`department_target_set`, with the department, school year, old and new number), and the department's active Department Uploaders get an in-app notification: "CCIS's target for SY 2026–2027 is now 5 services."
- Another campus's Extension Director, or any other role, gets a 403 on save and a 404 on another campus's page; Campus Directors and the President see the numbers on the campus page, not this form.

### Progress

- A campus's progress for a school year = its **published** records whose `end_date` falls within that school year.
- Shown as "7 of 20 services completed, 13 to go". At or above the target: "22 of 20 services completed. Target met." No target: "No target set for this school year", with the count still shown.
- **Behind pace** (the flag the spec asks for): in the current school year, a campus is behind when its count is below its target times the share of the school year that has passed (rounded down). In a finished school year, behind means the target was not met. Campuses with no target are never flagged. Departments use the same rule against their department target.
- **Quiet**: in the current school year, nothing completed (by end date) in the last 60 days. The 60 lives in `config('extrack.tracking.quiet_days')`. Not shown for past school years.

### Dashboard cards

- **Campus dashboards** (Extension Director, Department Uploader, Campus Director): a target card above the drafts, for the current school year: the progress line, a progress bar, and "Open campus page". The count opens the repository filtered to the campus and school year. A Department Uploader's card adds a second line for their own department ("CCIS: 3 of 5 services completed, 2 to go", opening the repository for that department and school year). The Extension Director's card has a "Divide among departments" link.
- **President's dashboard**: a "SY 2026–2027 targets" panel after the totals: the university progress line, then one bar per campus with its numbers and a "Behind pace" or "Quiet" tag; each row opens that campus's page. The campus table's campus name links to the campus page too (the row's records link stays on the numbers). With no targets for the current school year, the panel says "No targets set for SY 2026–2027" with a "Set targets" button.

### Campuses overview (`/campuses`, President)

School-year picker (default: current). One row per campus, by name:

```text
Campus     Latest completed                          Progress           Drafts
Bilar      Mangrove Rehabilitation Training          9 of 17  ▓▓▓▓░░       3
           CCIS · ended 4 Dec 2026
Candijay   Nothing completed in the last 60 days     2 of 17  ▓░░░░░       0   Quiet · Behind pace
```

A footer row gives the university totals and target. Each campus name opens its campus page; counts open the repository; "Drafts" is a plain count. People reached is not shown on the Campuses pages (decided 2026-12-30).

### A campus page (`/campuses/{campus}`)

School-year picker. In order:

1. Progress line and bar, with the tags.
2. Totals for the school year: services completed, barangays served (links to the Map page filtered to the campus and school year), amount spent. Reuse the `_totals` look. No people reached (decided 2026-12-30).
3. Recently completed: the latest 10 by end date, newest first, each with department, barangays and end date; "See all N in the repository".
4. By department: reuse `dashboard/_departments`, counted over the school year, with each department's target and progress ("3 of 5") and its "Behind pace" tag; each row opens the department page instead of the repository. The mismatch warning shows here when the department numbers do not add up to the campus share. The Extension Director sees a "Divide among departments" button.
5. A month-by-month bar chart over the school year's months (start month to end month), with its numbers in a table beneath; each month's count opens the repository for that month. CSS bars, as in the existing campus chart; no chart library.
6. Drafts waiting to be published: the count only, for those who may see drafts (decided 2026-12-30). The Extension Director and the President see the campus's count; a Department Uploader sees only their own department's (none while their account has no department); a Campus Director sees none.

### A department page (`/campuses/{campus}/departments/{department}`)

The department must belong to the campus, else 404. "Unassigned" has no page. Same school-year picker; totals, the month chart, and its services in the school year (newest first, 10 a page), each linking to its record. Above the totals, the department's target progress line and bar (or "No target set for this school year").

### Filters that make "every number links to its records" work

- The repository, the consolidated export and the Map page accept `school_year` (an id): records whose end date falls in that school year. It shows as a removable chip ("SY 2026–2027") the way category and sector links do today; it is not added to the visible filter bar (the user asked for fewer filters).
- The repository also accepts `month` (YYYY-MM) for the month chart's links, shown as a chip too.
- An unknown school year id sends the person back with the usual "filter not valid" message.

### Demo data

The demo seeder adds SY 2025–2026 (start 4 Aug 2025) and SY 2026–2027 (start 11 Aug 2026) with targets for every campus and, in SY 2026–2027, department targets for each campus, so the pages are not empty in a demo.

## Left to the builder

- Class names and how the progress figures are split between a service (e.g. `TargetProgress`, `SchoolYears`) and the controllers, following the existing Actions/Services pattern.
- Exact styling, within the existing panels, tables, chips and dark theme.
- Breadcrumbs: Campuses › Bilar › CCIS.
