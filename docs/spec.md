# EXTRACK system specification

Status: draft v0.13 (2026-12-14). After the research proposal defense, the panel scaled the system down to a **repository of completed extension services**. After meeting the mentor, the extension directors added four modules: the document repository, campus tracking, departments, and targets with analytics (sections 3.4, 4.1, 6.4 and 6.5). EXTRACK still stores **completed** services only; campus tracking shows each campus's recently completed services and its progress against its target (section 6.4). Anything marked **[Open]** is not final, and section 12 lists those items. Record changes in the [change log](#13-change-log).

## 1. Purpose

EXTRACK is the central repository of the documents behind Bohol Island State University (BISU) extension services. Each campus records its services with the accomplishment report, photos and supporting documents, under the department (college) that ran them. EXTRACK stores the files and makes every record searchable. It shows the work on a map of Bohol. It lets the university admin track each campus and department against the year's targets, and it produces analytics and reports across campuses.

### 1.1 Scope

| In scope | Removed by the panel (2026-11-09) |
|---|---|
| Recording completed services (accomplishment reports) | Extension requests and the request form |
| Storing and serving the documents and photos for each service | Campus Director and University President approval of requests |
| Search, filters and a read-only view of every record | Request statuses (Draft, Submitted, For President, Returned, Declined, Approved, Ongoing) |
| Map of services across Bohol | Overlap check before approval |
| Dashboards with totals by campus, category and year | Yearly campus extension budgets (money), allocations and top-ups |
| Consolidated and per-service report export | Approval notifications and overdue warnings |
| Accounts created by the University President (super admin) | Public sign-up and the role picker on the login page |
| **Added 2026-12-09:** campus tracking (section 6.4) | |
| **Added 2026-12-09:** departments within each campus (section 3.4) | |
| **Added 2026-12-09:** university and campus targets for extension services, with analytics (section 6.5) | |

EXTRACK still does not decide or approve anything. It records what was done and measures it against the targets the university admin sets. Targets count completed extension services per school year, not money, so they do not bring back the budgets the panel removed (confirmed 2026-12-26, section 6.5).

### 1.2 Provided by the university

BISU supplies the following. EXTRACK is built so each one can be plugged in without rework.

| Item | What we build until it arrives | **[Open]** to ask |
|---|---|---|
| Fonts and colours | **Colours received** (section 1.4): primary #330066, secondary #FFCC00, accent #FFFFFF. Typography and spacing are left to the developers. All fonts and colours sit in one set of design tokens, so changes are a one-file edit | The neutral palette; the university logo file (from Engr. Libay); whether EXTRACK keeps its name and "Crossing" mark or gets an assigned app identity |
| Database | Laravel migrations and Eloquent only (no engine-specific SQL), so it runs on MySQL, MariaDB, PostgreSQL or SQL Server. Developed on local MySQL | Engine and version, who hosts it, access for development, and whether EXTRACK gets its own database or tables inside an existing one |
| API | **Standard received** (section 1.4): EXTRACK's own API follows BISU's REST rules. Any university service EXTRACK calls (such as the identity provider) sits behind a service class with a local stand-in | The JSON request, response and error shapes, pagination parameters and rate limits (not yet written in the standard); access to the BISU Postman project |
| Hosting | **[Open]** not yet stated | Server, domain, HTTPS certificate, mail account for invites and password resets, and backups |

### 1.3 Deadline

- **The system is finished by the end of January 2027.** BISU presents it to the director in February 2027.
- Section 11.2 has the schedule and the dates by which the university's items are needed.

### 1.4 BISU software and integration standards

Source: *BISU Software and Integration Standardization*, version 1, September 25, 2026. Items the document assigns to a person ("%") and has not filled in yet are marked **Pending** with that person's name.

| # | Standard | What it says | What EXTRACK does |
|---|---|---|---|
| 1 | Architecture | Model-View-Controller. Laravel, CodeIgniter and Django are named as already following it | Laravel (MVC). Business logic stays in Actions and Services, called from controllers |
| 2 | API design | RESTful. Resource names are nouns, lowercase, with underscores | Every endpoint follows this, for example `/api/v1/services`, `/api/v1/services/{id}/documents`, `/api/v1/beneficiary_sectors` |
| 3 | Authentication | Invite only, no registration unless needed. Google sign-in is for Alumni systems. Zitadel or Clerk as the identity provider | Invite only (section 2.1). **[Open]** Zitadel or Clerk, and who runs it |
| 4 | Permissions | Role-based access control | Roles and permissions in section 2, enforced on the server |
| 5a–f | Errors and responses | One standard JSON shape for POST, GET, PATCH, PUT and DELETE requests, responses and errors; standard pagination, filtering and sorting parameters | **Pending** (not written yet). EXTRACK formats every response in one place, so the shape can be changed to the standard without touching each endpoint |
| 5g | Rate limiting | **Pending**, Daryl Valdez | Laravel's rate limiter, with limits set in configuration. Built for sign-in: 5 wrong passwords for one account from one address, or 50 from one address over all accounts, and sign-in waits 5 minutes |
| 6 | API versioning | Postman. One BISU Postman project with every member added | Version in the URL (`/api/v1`). Every endpoint is documented in a collection in the BISU Postman project. **[Open]** access to that project |
| 7a | University logo | One source file, same resolution and size. **Pending**, Engr. Libay | Uses the official file only |
| 7b | Application identity | Standardised application name, icon and description (examples: Procurement, Alumni Connect) | **[Open]** keep "EXTRACK" and the "Crossing" mark, or use an assigned name and icon |
| 7c | Colours | Primary #330066, secondary #FFCC00, accent #FFFFFF, and a neutral palette | Design tokens use these. **[Open]** the neutral palette. #FFCC00 is too light for text on white, so it is used for fills and highlights, not text |
| 7d–e | Typography and spacing | Left to the developers | One type scale and one spacing scale in the design tokens |
| 7f | Layout | Left sidebar | Left sidebar navigation, as in the prototype |
| 7g | Footer | Three columns: BISU logo (left), copyright and year (centre), social media and developers (right). Terms and Conditions link | As specified. A draft of the Terms and Conditions is on the page and says it is waiting for approval. **[Open]** BISU's approval of that text, and the social media links |
| 7h | Header | Two columns: app logo and name (left); user profile, settings and logout (right) | As specified |
| 7i | Component library | **Pending**, Daryl Valdez | **[Open]** its technology and when it is available. This affects the choice of UI stack (section 11) |
| 7j | UX and interaction | Loading states (developers; background motion graphics with the motion.dev library), notifications (developers), others (developers) | Loading states use motion.dev. Notifications appear in the notification center (7m) |
| 7k–l | Design philosophy and visual style | Minimalism, intuitive for users | Plain screens, few actions per screen |
| 7m | University-wide application shell | University header; application switcher (a portal linking every BISU system); user profile on the right of the header; notification center beside the profile; breadcrumbs | All five are included. **[Open]** whether BISU provides the shell as shared components, and where the application switcher gets its list of systems |
| — | Other matters | Benefits for faculty developers; subscriptions and other software requirements; official repository | **[Open]** where the official repository is, so EXTRACK's code is kept there |

## 2. Roles

| Role | Scope | Adds and edits records | Views records | Manages the system |
|---|---|---|---|---|
| University President (**super admin**, the "university admin") | All campuses | No. Can delete a published record, with a reason | All campuses, every department | Yes: accounts, campuses, departments, categories, barangays, sectors, school years, targets and settings |
| Department Uploader (added 2026-12-14) | Own department of own campus | Yes, for their own department only | All campuses' published records; own department's drafts | No |
| Extension Director (was Campus Uploader) | Own campus | Yes, for any department of their campus (seldom used) | All campuses' published records; own campus's drafts | Divides the campus's target among its departments (section 6.5, added 2026-12-26) |
| Campus Director | Own campus | No | All campuses' published records; own campus's tracking page (section 6.4) | No |

- Each department (college) has its own uploader: the **Department Uploader**, tied to one campus and one department, adds and edits only that department's records. A department can have more than one Department Uploader account (a co-worker, leave cover or a handover). The campus's **Extension Director** (the role first called Campus Uploader, 2026-11-18) can still add records for any department of the campus, but seldom does (decided 2026-12-14). Role names are kept in configuration and can be renamed without code changes.
- The separate System Admin role is gone. The University President is the super admin.
- There is exactly one University President (decided 2026-12-13). The Users page cannot invite, edit, deactivate or reactivate a President; handing the office to someone else is done by IT with a server command (`php artisan extrack:president`), which makes one account President and switches off the old one, and is written to the activity log.
- The University President is the "university admin" who sets targets and tracks campuses (decided 2026-12-26). If BISU later wants a university-level extension office (for example the Director for Extension) to do this instead, it would get its own role with the same view and target rights.
- **[Open]** Who does the day-to-day account work? If the President delegates it, a staff member (for example in the Extension Office) could get an "Admin" account with the same system rights but no reporting role.
- Uploading is by department (decided 2026-12-14, replacing the 2026-12-12 rule that one uploader covered the whole campus).

### 2.1 Accounts

- Invite only, as the BISU standard requires (section 1.4, item 3). There is no public sign-up. The super admin invites every user, with a fixed role and campus. The login page has no role picker.
- Everyone signs in with their own BISU account (an `@bisu.edu.ph` email, for example `bal_584473@bisu.edu.ph`). The President invites that email; nobody creates a separate EXTRACK account (decided 2026-12-30). The invite form refuses other emails. For a special case (someone with no BISU account), the President ticks "Not a BISU email" and gives a reason, which goes to the activity log; IT's `extrack:president` command takes `--any-email` for the same case. The domain is a setting (`extrack.email_domain`).
- Sign-in goes through the university's identity provider, Zitadel or Clerk **[Open]: which one, and who runs it**. Passwords, password resets and invite emails are then handled by the identity provider, and EXTRACK stores no passwords. EXTRACK keeps each user's role, campus and active status.
- Fallback if the identity provider is not ready by the January cutoff: Laravel's own login with invite links. **[Open]** which mail service BISU allows for the invite emails.
- Google sign-in is not used. The standard reserves it for Alumni systems.
- Accounts are deactivated, never deleted, so names stay on the records they created.

### 2.2 Campus scoping

- Campus-bound users can add and edit only their own campus's records, and Department Uploaders only their own department's. This is enforced in queries and policies, not only hidden in the UI.
- **[Open]** Can campus users read other campuses' records (the earlier design showed every campus's completed work on the map so directors could learn from each other), or only their own?

## 3. Service records

A **service record** is one completed extension service with its accomplishment report. It replaces the old extension request. Services are recorded only after they end; there is no ongoing or planned state (confirmed with the user, 2026-12-09).

### 3.1 Fields

- Reference code, generated by EXTRACK (for example `CAL-2026-014`) **[Open]: or the code the Extension Office already uses**
- Campus
- Department (college) within the campus, for example CCIS (section 3.4)
- Title
- Description: what was done and for whom
- Category: Agriculture & Fisheries, Livelihood, Health, Education, Environment, Technology & Digital, Others **[Open]: confirm the list with the Extension Office**
- Municipality and barangays (one or more)
- Actual start and end dates
- Beneficiaries reached: number and sectors (fisherfolk, women, youth, senior citizens and so on)
- Partner agencies or LGU (optional)
- Amount spent (₱), for information only. There is no budget tracking.
- Narrative of what was done and the outcome
- Photos
- Supporting documents (section 4)
- Encoded by, published by, and the dates of both

Beneficiaries, sectors, amount spent and the narrative are also in the accomplishment report. The uploader types them in for now; reading them from the report automatically is a planned feature (section 11.3).

### 3.2 Record states

```text
Draft ─publish─▶ Published ─(super admin)─▶ Deleted (soft, with a reason)
```

| State | Meaning | Who can see it |
|---|---|---|
| Draft | Being encoded, can be incomplete | The department's Department Uploaders and the campus's Extension Director |
| Published | In the repository, counted in dashboards and reports | Everyone allowed to view the campus (section 2.2) |
| Deleted | Hidden from the repository, kept in the database with who deleted it and why. The super admin reads it and its files under **Deleted records**; it cannot be edited, exported or restored there | Super admin |

- Department Uploaders publish their department's records; the Extension Director can publish any of the campus's records.
- **[Open]** Does a published record need the Campus Director's confirmation first? The panel removed approvals, so the current design says no.
- Editing a published record is allowed for its department's Department Uploaders and its campus's Extension Director, and is written to the activity log (section 9). **[Open]** whether records lock after a period, such as the end of the reporting year.

### 3.3 Past reports

- **[Open]** Should the Extension Office's existing reports from earlier years be encoded into EXTRACK? If so, which years, who encodes them, and is a scanned report enough without every field filled in?

### 3.4 Departments (added 2026-12-09)

Each campus has departments (colleges), for example CCIS (College of Computing and Information Sciences). Every service record belongs to one department of its campus.

- **List:** the super admin keeps each campus's departments in Reference data, with a short code (CCIS) and the full name. A department can be hidden when it closes. Hidden departments stay on old records but no longer appear in the form.
- **On the form:** the uploader picks the department from their own campus's list. The field is required before publishing.
- **Viewing:** in the repository, on the map, in campus tracking (section 6.4) and in the analytics (section 6.5), the university admin picks a campus, then one of its departments, and sees that department's services.
- **Who sees it:** everyone who can view published records can filter by department. The President picks a campus, then a department. Extension Directors, Department Uploaders and Campus Directors also see their own campus's breakdown by department on their dashboard (decided 2026-12-12).
- **One department per service** (decided 2026-12-12). Allowing several would need a list instead of a single field.
- **Records published before departments existed** show as "Unassigned". The next time the Extension Director edits one, the form asks for its department (decided 2026-12-12).
- **Departments by campus** (given by the user, 2026-12-12):

| Campus | Departments |
|---|---|
| Main | CEA College of Engineering and Architecture; CTE College of Teacher Education; CAS College of Arts and Sciences; CBM College of Business and Management; COT College of Technology |
| Balilihan | CCIS College of Computing and Information Sciences; CTAS College of Technology and Allied Sciences; CCJ College of Criminal Justice |
| Bilar | CAS College of Agricultural Sciences; CBM College of Business and Management; CTAS College of Technology and Allied Sciences |
| Calape | CTE College of Teacher Education; CF College of Fisheries; CTAS College of Technology and Allied Sciences; CHAS College of Health and Allied Sciences |
| Candijay | CFMS College of Fisheries and Marine Sciences; CTE College of Teacher Education; CTAS College of Technology and Allied Sciences |
| Clarin | CSM College of Science and Management; CTE College of Teacher Education |

- **[Open]** Calape's official names: the list given was "College of Fisheries / Fisheries & Aquatics", "College of Technology (CT) / College of Technology and Allied Sciences (CTAS)" and "Midwifery / Health and Allied Sciences". The system uses CF College of Fisheries, CTAS and CHAS College of Health and Allied Sciences until they are confirmed. The CF and CHAS codes are placeholders. The super admin can rename them in Reference data.

## 4. Document storage

EXTRACK stores the documents for each service.

- **Document types:** accomplishment report (the signed file), attendance sheets, photos, barangay letter of request, project proposal, MOA or partnership letter, and other. Each file is tagged with its type. **[Open]** which types are required before a record can be published.
- **File formats:** PDF, DOCX, XLSX, JPG, PNG and WebP. The limit is 20 MB per file. **[Open]** confirm the limit with how large the scanned reports are.
- **Photos:** up to 15 per record (`extrack.files.max_photos`), uploaded several at a time through their own picker. Photos are kept as the original files, at full size. **[Open]** the BISU server's upload limits (`post_max_size`, `upload_max_filesize`, `max_file_uploads`). A save with many full-size photos can pass 100 MB, and PHP allows 20 files per save on the development machine.
- **Storage:** private disk. Files are never public and are served only through EXTRACK to users allowed to view the record. **[Open]** where the files live: a BISU server or a cloud service, decided with the university's IT office.
- **Viewing:** PDFs and images open in the browser. Each file can be downloaded on its own, with its original file name. **[Open]** a "Download all" ZIP per record.
- **Backups:** the database and the files are backed up together on a schedule. **[Open]** frequency and where the backups are kept.
- **Privacy (Data Privacy Act of 2012):** attendance sheets and photos contain names, signatures and faces. Only signed-in users with access to the record can open them, and every download is logged. **[Open]** how long records and files are kept.
- Replacing a file keeps the old version until the record is saved, and the change is logged.

### 4.1 Repository for extension documents (added 2026-12-09)

The extension directors describe EXTRACK as "a repository for documents needed for extension". Today every document belongs to a service record: the accomplishment report, attendance sheets, photos, the letter of request, the proposal and the MOA.

- **[Open]** whether EXTRACK should also keep documents that do not belong to one service. Examples: blank templates and forms, extension policies and guidelines, standing MOAs with partner agencies, and campus or university extension plans. If so, they would go in a separate document library with its own categories. It would need answers on who can upload to it, whether it is per campus or university-wide, and who can see each document.
- **[Open]** the list of documents each service must have before it can be published (section 4, Document types).

## 5. Repository

- **List:** every published record the user can see, newest first.
- **Search:** title, description, narrative, code, municipality, barangay and partners. **[Open]** searching the text inside uploaded PDFs.
- **Filters:** campus, then department within that campus, and year. Places are found through the search box.
- **Sort:** newest first.
- **Record page:** all fields, a photo gallery, the document list with view and download, who encoded and published it, and the edit history.
- **Similar services (optional) [Open]:** the earlier overlap check could become a "similar past services in this barangay" panel on the record page, using the same keyword method, or AI text embeddings in production. It is advice only and never blocks anything.

## 6. Dashboards

### 6.1 University President

1. Totals for the selected year: services completed, people reached, barangays served, amount spent
2. Services completed per campus (chart), and a campus table: services, people reached, barangays, amount spent
3. Services by category
4. Recently published records across all campuses
5. ~~Map of all services~~ **Dropped 2026-12-26:** the Map page in the sidebar shows every campus's services, and the dashboard's barangay figures open it, filtered to match
6. Drill-down from any number to the records behind it

7. **Added 2026-12-09:** the university target for the school year and each campus's progress against its share (section 6.5), linking to each campus's tracking page (section 6.4)

### 6.2 Extension Director and Department Uploader

1. "Add completed service" button
2. Drafts not yet published (a Department Uploader sees only their department's)
3. Campus totals for the year: services, people reached, barangays, amount spent
4. Recently published records from the campus
5. ~~Campus coverage map~~ **Dropped 2026-12-26:** the "Barangays served" card opens the Map page, filtered to the campus and year
6. **Added 2026-12-09:** the campus's target for the school year and its progress: how many services the campus must complete, how many it has, and how many are left (section 6.5). **Added 2026-12-26:** a Department Uploader also sees their own department's target and progress

### 6.3 Campus Director

Read-only: the campus totals, the campus's target and progress, the campus's records, and the Map page (no map on the dashboard itself).

### 6.4 Campus tracking (added 2026-12-09)

The university admin can see what is happening at each campus and how far along it is. EXTRACK holds completed services only, so a campus's **happenings** are its recently completed services (for example "Recently completed: Mangrove Rehabilitation Training, Dec 4"), and its **status** is its progress against its target (confirmed with the user, 2026-12-09).

- **Overview of all campuses:** one row or card per campus for the selected year. Each shows:
  - its most recently completed service, with its department and end date;
  - services completed, the campus target and progress (for example 12 of 20, 60%);
  - people reached;
  - how many drafts are waiting to be published.

  Campuses behind their target, or with nothing completed recently, are easy to spot.
- **One campus's page:** the same figures in more detail:
  - **recently completed:** the latest services, newest first, each with its department, barangays and end date;
  - its departments, each with services completed and people reached;
  - a monthly timeline of completed services;
  - the campus's drafts count;
  - its coverage on the map.
- **One department's page:** picking a department, for example CCIS, shows that department's services, totals and timeline, with links to each record.
- Every number links to the records behind it in the repository.
- Campus Directors see their own campus's page. **[Open]** whether they see other campuses' tracking pages.

### 6.5 Targets and analytics (added 2026-12-09)

**Targets.** The University President, as the university admin, sets the university's target for extension services for a school year, then divides it among the campuses, so each campus knows how many extension services it must complete that school year (decided 2026-12-26).

- A target counts **completed extension services** (decided 2026-12-26). People reached and amount spent are still shown, but they are not targets.
- The period is a **school year**, shown as "SY 2026–2027" (decided 2026-12-26).
- **The President sets the school years** on the Targets page (decided 2026-12-26), so a change in BISU's calendar needs no IT work:
  - The President adds a school year by entering its start date, for example 11 August 2026 for SY 2026–2027. The name comes from the start date's year.
  - A school year ends the day before the next one starts, so there are no gaps or overlaps between them and every record falls in exactly one. The newest school year ends one year after its start until the next one is added.
  - The President can change a start date. Progress is worked out from the dates each time, so records move to the right school year on their own. The change is written to the activity log.
  - A school year can be removed only while it has no targets.
  - The current school year is the one that today falls in. If none has been set, the dashboards show "No school year set yet" and the President's dashboard links to the Targets page.
- The President enters the university target, for example 120 services for SY 2026–2027.
- The President gives each campus its share. EXTRACK offers an even split as a starting point, and the President can change any campus's number. EXTRACK shows how much of the university target is still unassigned, and it warns when the campus shares add up to more or less than the target. It does not block the save.
- Each campus sees its own target and progress on its dashboard: the Extension Director, the Department Uploaders and the Campus Director, for example "SY 2026–2027: 7 of 20 services completed, 13 to go". A campus with no target yet sees "No target set for this school year".
- Changing a target is written to the activity log, and the campus's users are notified in the app.
- Progress counts the campus's published records whose end date falls within the school year.
- **Department targets** (decided 2026-12-26): the campus's **Extension Director** divides the campus's share among its departments, so each department knows how many services it must complete.
  - It works like the President's split: an even split as a starting point, a live count of what is still unassigned, and a warning when the department numbers add up to more or less than the campus's share. It does not block the save.
  - Only the campus's visible departments get a number. Records with no department count towards the campus but towards no department.
  - If the President later changes the campus's share, the department numbers stay as they are, and the campus sees the warning until the Extension Director divides it again.
  - Department Uploaders see their own department's target and progress on their dashboard, for example "CCIS: 3 of 5 services completed, 2 to go". Campus Directors see every department's target of their campus but cannot change them.
  - Changing a department target is written to the activity log, and that department's Department Uploaders are notified in the app.
- **[Open]** whether targets are set per category (for example a number of health services).

**Analytics.** A page for the university admin, filtered by year, campus and department:

- target against actual, per campus and per department;
- services and people reached per month, and compared with the previous year;
- services by category and by beneficiary sector;
- barangays and municipalities reached, and the ones not reached yet;
- amount spent per campus.

Every chart has a plain table of its numbers beneath it, and every figure links to the records behind it. The figures can be exported with the consolidated report (section 7). **[Open]** which figures the extension directors need most, and whether CHED or the university's planning office needs a particular format.

## 7. Reports and export

- **Consolidated report:** whatever the repository filters show (for example one campus, one year, one category), with totals, summaries by campus and category, and the list of services. Saved as PDF or downloaded for Excel.
- **Per-service report:** one record's accomplishment report with its details, photos and signature lines. Saved as PDF or downloaded for Excel.
- Both layouts in the prototype are samples. **[Open]** the Extension Office's or CHED's official templates, the reporting period (quarter, semester or year), and the required file type.

## 8. Map

A map of Bohol with a pin for every barangay that has a published service. Pins show the number of services and the campus colour. Selecting a pin lists that barangay's services, and selecting a service opens its record. Filters: campus, department, category and year.

Below the map, the same places are listed as text, grouped by town. Each barangay shows its five newest services, here and in the panel beside the map when its pin is selected; when it has more, a "See all N services" link opens the repository filtered to that barangay (and the map's filters). A "Find a town or barangay" box narrows the list as you type.

**[Open]** Map provider: the prototype uses OpenStreetMap through Leaflet. Google Maps needs an API key with billing. Barangay coordinates also need an official source.

## 9. Activity log and notifications

- **Activity log:** every create, publish, edit, delete, file upload, file replacement and file download, with who, when and what changed. The super admin can view it. Opening the same file again within 30 minutes is not logged twice.
- **Notifications (in-app):** a record is published (to the President, the campus's Campus Director and the campus's Extension Director; added 2026-12-14). No notification is sent for account changes: the only person who could receive it is the one President (decided 2026-12-13). A new account gets its invite link from the Users page. **[Open]** whether email is sent for anything besides the invite.

## 10. Data model (v2)

```text
campuses            id, name, municipality_id
departments         id, campus_id, code, name, is_hidden                      (added 2026-12-09)
municipalities      id, name
barangays           id, municipality_id, name, latitude, longitude
categories          id, name
sectors             id, name
users               id, name, email, password, role (president | extension_director | department_uploader | campus_director),
                    campus_id (null for the President), department_id (Department Uploaders only;
                    added 2026-12-14), is_active, last_login_at
school_years        id, starts_on (unique; the end is the day before the next start), timestamps
                                                                             (added 2026-12-26)
targets             id, school_year_id, campus_id (null = the university target), department_id (a department's
                    target within its campus; added 2026-12-26), services_target,
                    set_by, timestamps                                       (added 2026-12-09)
services            id, code, campus_id, department_id, title, description, category_id,
                    start_date, end_date, beneficiaries, partners, amount_spent, narrative,
                    state (draft | published), encoded_by, published_by, published_at,
                    timestamps, soft deletes, deleted_by, delete_reason
service_barangay    service_id, barangay_id
service_sector      service_id, sector_id
documents           id, service_id, kind (report | attendance | photo | letter | proposal | moa | other),
                    original_name, path, mime, size, uploaded_by, replaced_by_id, created_at
activity_log        id, user_id, action, subject_type, subject_id, changes (json), created_at
settings            key, value
notifications       Laravel default
```

Removed from v1: `extension_requests` (replaced by `services`), `request_events`, `request_remarks`, `overlap_flags`, `request_embeddings`, `university_budgets`, `campus_budgets`, `budget_changes`.

## 11. Implementation notes

- Laravel 13 (MVC, as the BISU standard requires). **[Open]** the UI stack, to be settled in architecture planning. It has to fit the university header, footer, left sidebar, application shell and component library (section 1.4), so the prototype's Filament panel may not carry over.
- REST API under `/api/v1`, following the BISU naming rules, with responses formatted in one place (section 1.4, items 2, 5 and 6), and a Postman collection in the BISU project.
- Roles: a PHP enum `App\Enums\Role` (`President`, `ExtensionDirector`, `DepartmentUploader`, `CampusDirector`) and policies, with labels and permissions in `config/extrack.php`. The President's super admin rights come from the role, not a separate flag. **[Open]** add `Admin` if the President delegates account work, or a university-level extension role if someone other than the President sets targets.
- Campus scoping: a global scope on `Service` when the user is campus-bound, plus policy checks on every action.
- Business logic in Actions (`app/Actions`): `CreateService`, `UpdateService`, `PublishService`, `DeleteService`, `AttachDocument`, `ReplaceDocument`, `CreateUser`, `DeactivateUser`. Each writes the activity log.
- Files: a controller streams documents from the private disk after a policy check and logs the download.
- Filament resources: `UserResource` (super admin only), `ServiceResource`, and reference data (campuses, departments, barangays, categories, sectors).
- Exports: PDF (a print layout or a PDF library) and Excel (CSV now, XLSX if the template needs it).

### 11.1 What changes in the prototype

The prototype shown at the defense still has the request and approval workflow. To match this spec:

- Remove: the request form and drafts, the Campus Director's approval screens, the President's final approval, the overlap decision, campus budgets, and approval notifications.
- Keep and rework: the accomplishment report form becomes "Add completed service"; the Archive becomes the repository; the map, the President's per-campus chart and both exports stay.
- Replace the login role picker with fixed roles on each account, and add a Users page for the President.

These changes go straight into the production build (section 11.2) rather than into the prototype.

### 11.2 Build order and schedule

The deadline is the end of January 2027 (section 1.3). That leaves about 11 working weeks, with the Christmas break as buffer.

| Week | Dates | Build | Needed from BISU by the end of the week |
|---|---|---|---|
| 0 | Nov 9 to 15 | Meeting this week; settle section 12; finalise this spec; send BISU the list in section 1.2 | Answers to section 12, and an IT contact person |
| 1 to 2 | Nov 16 to 29 | Roles, accounts and the Users page (super admin); campuses, municipalities, barangays, categories, sectors, seeders; `Service` resource with campus scoping and policies | Database engine, version and development access (Nov 27) |
| 3 to 4 | Nov 30 to Dec 11 | Document storage (upload, tagging, view, download, replace, activity log); repository list, search, filters and record page | API documentation and test credentials; hosting details (Dec 11) |
| 5 | Dec 14 to 23 | Dashboards (President, Extension Director, Campus Director) and the map | Brand guide, fonts and colours (Dec 18) |
| — | Dec 24 to Jan 3 | Holiday break; buffer only | Official report template (by Jan 4) |
| 6 to 7 | Jan 4 to 15 | Reports and export; notifications and invite emails; backups; apply the university brand; connect the university database and API | — |
| 8 | Jan 18 to 22 | Testing with the Extension Office; encode a sample of past reports | Extension Office staff available to test |
| 9 | Jan 25 to 29 | Fixes; deploy to the BISU server; user guide and handover | Server ready |
| Feb 2027 | | Presentation to the director | |

- If a university item is late, building continues against the placeholder in section 1.2, and connecting the real item moves to weeks 6 to 7. Anything not received by **Jan 15** ships with the placeholder and is listed as pending in the handover.
- **Added 2026-12-09:** departments, campus tracking, and targets with analytics join the build. They come after the map and exports and before testing with the Extension Office. The schedule above will be revised once questions 20 to 27 in section 12 are answered, because the answers change how large these modules are.
- The prototype is not reworked separately. Time goes into the production build, which reuses the prototype's screen designs, map and report layouts.

### 11.3 Planned features

The first feature below is built. The others are agreed in principle but are not yet in the build plan, and each needs the answers listed with it.

**Scan with a phone (QR code). Built 2026-12-14 for the report, and 2026-12-19 for the other documents.** When the uploader marks the report, or a file under Other documents, as a scanned copy, EXTRACK shows a "Scan with my phone" button on the record form. It shows a QR code on the computer screen. The uploader scans it with their phone, photographs the paper page by page, and the pages go to that record.

- The phone is not signed in, so the QR code holds a short-lived link that opens on one phone only and is tied to that uploader. Its token is stored only as a hash.
- The photographed pages are joined into one PDF when the record is saved, so the record still has a single report file. It is saved as a scanned copy and named "<title> – scanned report.pdf". The PDF may not be larger than the file limit; if it is, the save fails and the pages are kept.
- A draft cannot be saved without a report file, so the QR code works before the record exists, through a temporary scanning session. The pages are kept for 24 hours and deleted once the record is saved, or when the uploader cancels.
- If the uploader also chooses a file, the chosen file is used and the scanned pages are not.
- Each file under Other documents (attendance sheet, letter, proposal, MOA, other) has its own QR code, and the phone shows which one it is scanning. Its PDF is named after its kind, such as "<title> – scanned attendance sheet.pdf", with a number when the record already has one. Either the whole save succeeds or every scan is kept.
- The phone has to reach the server. This works on the BISU server. In a local demo, the phone and the laptop must be on the same Wi-Fi (see the README).
- **The phone works as a scanner (added 2026-12-19).** After each photo it finds the page, straightens it, evens out shadows, whitens the paper and sharpens the text. The uploader sees the result before keeping it, and can fix the corners, turn the page, turn the clean-up off or retake the photo. The phone warns when a page looks blurry, is too small in the photo, or may be cut off; the warning never stops the uploader. All of this happens on the phone, with no outside service. A page is kept at up to 2400 pixels on its long edge, about 200 dots per inch on A4.
- The phone's own camera app takes the picture. A live scanner view inside the page needs an https address, which the local demo does not have.
- A page that is bent or folded is straightened only by its four corners, so it should lie flat.
- Not built: activity photos still use the normal upload. **[Open]** whether the campuses want to send those from the phone as well.

**Fill in the form from the accomplishment report (added 2026-12-09).** When the uploader attaches the accomplishment report, EXTRACK reads it and fills in the fields that are already written there: the dates, people reached, sectors, amount spent and a first draft of the narrative. Filled fields are highlighted, and the uploader checks and corrects each one before saving. EXTRACK never saves a value from the report that no one has checked.

- How well it works depends on the file:
  - **DOCX, or a PDF saved from Word:** EXTRACK reads the text directly. This is reliable, free, and runs on the BISU server.
  - **A scanned paper report:** the text has to be recognised first (OCR). OCR on the server (Tesseract) reads clean typed pages but struggles with handwriting, stamps and tables. An AI model reads scans far better, but it sends the report, with names and signatures, to an outside service. That needs the university's approval under the Data Privacy Act, an internet connection, and a cost per page.
- Finding the right number in the text is reliable only if reports follow one template with labelled entries (for example "Number of beneficiaries: 45"). This depends on the official template (question 7).
- Suggested order: the typed fields work first, as now. Auto-fill for DOCX and digital PDFs comes next. Scanned reports come last, and only if the university allows it.
- **[Open]** five to ten real accomplishment reports (typed and scanned) to test with; whether campuses fill the report on a computer or by hand; and whether an outside AI service is allowed.

## 12. Open questions

1. Roles: ~~who uploads at each campus~~ **answered 2026-12-14:** each department's Department Uploader, with the Extension Director as a campus-wide fallback. Still open: Does the President do account work personally or delegate it? (The Extension Director's Assistant was removed on 2026-11-18.)
2. Visibility: can campuses see each other's records, or only their own?
3. Records: are approvals truly gone, or does the Campus Director still confirm a report? Do records lock after a period?
4. Fields: the official category list and reference code format.
5. Documents: which are required, the file size limit, and whether past years' reports are encoded.
6. Storage: a BISU server or cloud, backups, and how long records are kept.
7. Reports: the official template, reporting period and file type.
8. Similar services panel: keep it (and the AI method), or drop it?
9. Email: which service, and what gets emailed.
10. Map: provider and the source of barangay coordinates.
11. University items (section 1.2): what the API is for, the database engine and hosting, the brand guide, and the dates each will be delivered.
12. Who "the director" in February is, and what they need to see in the presentation.
13. Identity provider: Zitadel or Clerk, who runs it, and when EXTRACK can connect to it.
14. Component library (Daryl Valdez): its technology and when it is available.
15. The standard JSON shapes, pagination parameters and rate limits: when they are published.
16. Application identity: EXTRACK's official name, icon and description, and the university logo file (Engr. Libay).
17. The neutral palette, BISU's approval of the draft Terms and Conditions, and the footer's social media links.
18. Whether BISU provides the application shell (header, application switcher, notification center) as shared components.
19. The official repository for the code, and access to the BISU Postman project.
20. ~~University admin~~ **Answered 2026-12-26:** the University President sets targets and tracks campuses (section 2).
21. ~~Status and happenings~~ **Answered 2026-12-09:** EXTRACK keeps completed services only. A campus's happenings are its recently completed services, and its status is its progress against its target (section 6.4).
22. Targets: **partly answered 2026-12-26:** a target counts completed services, per school year (section 6.5). The President enters each school year's dates in EXTRACK. Campuses divide their share among departments: the Extension Director sets each department's number (answered 2026-12-26). Still open: whether there are targets per category.
23. ~~Departments~~ **Answered 2026-12-12:** the list for each campus is in section 3.4; one department per service; older records show "Unassigned" until edited. Still open: Calape's official department names and codes.
24. ~~Campus Uploader and departments~~ **Answered 2026-12-12, changed 2026-12-14:** each department has its own uploader; the Extension Director covers the whole campus (section 2).
25. Document repository: should EXTRACK also keep documents not tied to one service, such as templates, forms, policies and standing MOAs? Who uploads and who sees them (section 4.1)?
26. Analytics: which figures the extension directors need most, and any required format (section 6.5).
27. Campus Directors: can they see other campuses' tracking pages (section 6.4)?
28. Report auto-fill: can we have five to ten real accomplishment reports to test with? Are they typed or handwritten? Is an outside AI service allowed for scanned reports (section 11.3)?

## 13. Change log

| Date | Change | Reason |
|---|---|---|
| 2026-10-28 | First draft | Initial planning |
| 2026-10-28 | Renamed RIE Director to Extension Director (Director of Extension). The University President now gives final approval to every request after campus approval. Removed the budget threshold and the "Needs President's approval" option. Added yearly campus budgets with an over-budget warning | Clarified with the extension office |
| 2026-10-28 | Requests go one way only: the Extension Director requests, the Campus Director of the same campus approves, then the President. Removed Campus → Extension requests; the Extension Director no longer approves anything. Campus Directors cannot act on other campuses' requests | Clarified by the user |
| 2026-10-29 | Added the extension map for all three roles, showing every campus's ongoing and completed services with photos (no budgets for other campuses). Added accomplishment report photos to the archive | Suggested by the user, so directors can learn from other campuses |
| 2026-10-29 | Supporting documents: several tagged files per request, viewable and downloadable by the Campus Director and the President, with a warning when the barangay letter or project proposal is missing | Requested by the user |
| 2026-10-29 | Beneficiary sectors can be added from the request form. The prototype now saves its data in MySQL and uploaded files on the server, so it works across browsers and devices | Requested by the user |
| 2026-10-29 | The University President sets each campus's yearly extension budget (previously the System Admin). Changes are logged and the campus is notified | The President sets the budgets |
| 2026-10-29 | The President also sets the university extension budget, divides it among campuses (with an automatic split), and keeps the rest as a reserve for mid-year top-ups | Requested by the user |
| 2026-10-29 | Overlap check: documented the prototype's keyword method and weights, and set the production design to AI text embeddings with an optional AI explanation, people deciding, privacy limits, a keyword fallback and an evaluation plan. Added the budget tables to the data model | Planning for production |
| 2026-11-07 | Accounts are created by an admin; no public sign-up. Consolidated report export added with a sample layout | Decided by the user |
| 2026-11-08 | Removed the Campus Director's Assistant role. Added per-service report export with a sample layout | The role had no task of its own; requested by the user |
| 2026-11-09 | **Scaled down to a repository of completed services.** Removed extension requests, the approval workflow, request statuses, the overlap check before approval, campus budgets and approval notifications. Added document storage, record states (Draft, Published), the activity log and data model v2. The University President is the super admin and the System Admin role is removed. Listed the open questions for this week's meeting | Proposal defense panel |
| 2026-11-09 | The university provides the fonts, colours, API and database (section 1.2). Deadline set: finished by the end of January 2027, presented to the director in February 2027. Added the schedule (section 11.2). The prototype will not be reworked separately | Told to the team after the defense |
| 2026-11-17 | Added the BISU Software and Integration Standardization (section 1.4): MVC, REST API naming, invite-only sign-in through Zitadel or Clerk, role-based access, standard JSON responses, Postman, university colours, header, footer, left sidebar, application shell and motion.dev loading states. Accounts now sign in through the identity provider (section 2.1). The UI stack is reopened for architecture planning | BISU standards document |
| 2026-12-02 | Added section 11.3, Planned features, with scanning the report by phone through a QR code. It is not in the build plan yet | Requested by the user |
| 2026-12-09 | Added four modules. (1) EXTRACK is the repository of documents needed for extension; a library for documents not tied to one service is an open question (section 4.1). (2) Campus tracking: the university admin sees each campus's activity and progress (section 6.4). (3) Departments within each campus, with every record tied to one; the admin can pick a campus, then a department such as CCIS, and see its services (section 3.4). (4) The university admin sets a university target for extension services and divides it among campuses, with analytics (section 6.5). Added `departments` and `targets` to the data model and questions 20 to 27. Also updated section 2 to the roles in use since 2026-11-18 (University President, Campus Uploader, Campus Director) | Extension directors, after the mentor meeting |
| 2026-12-09 | Campus tracking: EXTRACK keeps completed services only. A campus's "happenings" are its recently completed services, and its "status" is its progress against its target (section 6.4, question 21). Records keep all their fields, including people reached, sectors, amount spent and the narrative. Added a planned feature that fills these in from the accomplishment report for the uploader to check (section 11.3, question 28) | Clarified by the user |
| 2026-12-13 | One University President, enforced. The Users page never offers or accepts the President role and cannot change the President's account; IT hands the office over with the `extrack:president` command (promotes or invites the new President, switches off the old one, logs `president_changed`). Removed the account-change notification, since it only went to other Presidents | Decided by the user |
| 2026-12-12 | Departments: added each campus's list (section 3.4). One department per service; older records show "Unassigned"; uploaders cover the whole campus; campus users see their own campus's breakdown by department. Questions 23 and 24 answered; Calape's names still to confirm | Given by the user |
| 2026-12-14 | Uploading is by department. New role Department Uploader (one campus and one department; adds, edits and publishes only that department's records and sees only its drafts; any number per department). The Campus Uploader is renamed Extension Director and can still upload for any department of the campus, seldom used. Publish notifications also go to the campus's Extension Director. Added `users.department_id`. Question 24 changed, question 1 partly answered | Decided by the user |
| 2026-12-17 | Interface animations with the motion.dev library (standard 7j): dashboard charts and totals, filtered lists, photo viewer, dialogs, menus, notifications, toasts and the record form. None of them play for people who turn on "reduce motion". The landing page is unchanged | Requested by the user |
| 2026-12-17 | Repository filters cut to search, campus, department and year. The category, municipality, sector and sort controls are removed from the page; links that already carry them still work | Decided by the user |
| 2026-12-14 | Scan with a phone is built for the accomplishment report (section 11.3): QR code on the record form, photos joined into one PDF when the record is saved. Attendance sheets and photos keep the normal upload | Decided by the user |
| 2026-12-19 | Fixes from the final review of the whole project. A lost or expired invite, or a forgotten password, gets a new one-time link from the Users page (the President's comes from `extrack:president <email> --new-link`). A record's dates must be past and from 1980 on. A save is refused when someone else changed the record after the form was opened. A phone scan is saved exactly as the phone shows it. One-click demo sign-in never works in production | Found in review |
| 2026-12-19 | Scan with a phone also works for the files under Other documents, one QR code per file (section 11.3). Activity photos keep the normal upload | Requested by the user |
| 2026-12-19 | The phone page is now a scanner: it finds and straightens each page, removes shadows, sharpens the text and warns about blurry photos (section 11.3). Pages are kept at up to 2400 pixels instead of 2000, in files of about the same size | Requested by the user |
| 2026-12-19 | Dark mode on every page: a button in the header (in the user menu on phones). EXTRACK follows the device's setting until someone presses it, then remembers the choice in that browser. Reports and anything printed stay white | Requested by the user |
| 2026-12-19 | Gaps found when the project was checked against this spec: sign-in waits after repeated wrong passwords (section 1.4, 5g); a draft Terms and Conditions page; the President's dashboard has the campus table, and its totals and categories open the records behind them (section 6.1); the President can read deleted records (section 3.2); Laravel and its packages updated for security fixes. Still missing from section 6: a map on the dashboards | Approved by the user |
| 2026-12-21 | On the campus dashboards (Extension Director, Department Uploader, Campus Director) the big card is now Services completed, with People reached beside it as a small card. The President's dashboard still leads with People reached | Requested by the user |
| 2026-12-21 | Discarding a draft deletes only that draft's own files. Its folder is removed only when empty, because after a database reset a new record can share a folder with an older record's files | Requested by the user |
| 2026-12-25 | The landing page is rebuilt around photos from BISU extension activities (Bilar and Balilihan campuses): a wide group photo under the headline, the three features each beside a photo, a labelled photo grid of real projects, and a photo behind the closing band. The gate drawing stays on the signed-in pages only. BISU should confirm the photos, which show real people including children, may be shown publicly | Requested by the user |
| 2026-12-25 | Landing page motion (Motion, motion.dev): the hero's words rise in and the group photo opens on load, the photo drifts slightly while scrolled past, and each later section plays in once as it comes into view. Nothing is hidden with reduced motion on, if the script fails (shown after 3 seconds) or when printing | Requested by the user |
| 2026-12-26 | Dropped the map on the dashboards (sections 6.1 to 6.3). The Map page already shows the services with campus, year and category filters, and the dashboards link to it from their barangay figures; a second map would repeat it and slow the dashboards. This closes the last gap from the 2026-12-19 check | Decided by the user |
| 2026-12-26 | Targets: the University President sets the university's target for a school year (August to July by default) and divides it among the campuses. A target counts completed extension services. Each campus's Extension Director, Department Uploaders and Campus Director see how many services their campus must complete, how many it has and how many are left (sections 1.1, 2, 6.1, 6.2, 6.5 and 10; questions 20 and 22) | Decided by the user |
| 2026-12-26 | School years: the President sets them on the Targets page by entering each one's start date; each ends the day before the next starts, so none overlap. Added `school_years` to the data model, and targets now point to a school year (sections 2, 6.5 and 10; question 22) | Decided by the user |
| 2026-12-26 | Department targets: the campus's Extension Director divides the campus's target among its departments, with the same even split, unassigned count and warning as the President's split. Department Uploaders see their department's target and progress. Added `department_id` to `targets` (sections 2, 6.2, 6.5 and 10; question 22) | Decided by the user |
| 2026-12-30 | Accounts are BISU accounts: every user signs in with their own `@bisu.edu.ph` email, invited by the President as before. No separate EXTRACK account is created. Other emails only as a special case, with a reason in the activity log (section 2.1) | Decided by the user |
| 2026-12-30 | The map's list of places shows five services per barangay with a link to the rest in the repository (new barangay filter there), and gets a search box for towns and barangays (section 8) | Requested by the user |
| 2026-12-30 | School years, targets and campus tracking are built (section 6.5): the Targets page, the Department targets page, progress on the dashboards and the Campuses pages. The demo data has two school years with targets | Built as decided on 2026-12-26 |
