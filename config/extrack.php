<?php

return [
    // One-click sign-in as anyone. Never in production, whatever APP_DEMO says: it would open the President's account.
    'demo' => env('APP_DEMO', false) && env('APP_ENV', 'production') !== 'production',
    'report_reader' => env('EXTRACK_REPORT_READER') ?? 'null',   // later: 'template'. Laravel reads =null in .env as no value
    'auth_provider' => env('AUTH_PROVIDER', 'local'),          // later: 'zitadel'
    'invite_days' => 7,
    'email_domain' => 'bisu.edu.ph', // accounts are BISU accounts; the President can let another email in for a special case. null = any email
    'per_page' => 10, // rows on each page of every paged table (users, repository, deleted records, activity log, settings lists)
    // Wrong passwords allowed before sign-in waits: for one account from one address, and for one address over all accounts
    // (higher, because a whole campus can share one address).
    'sign_in' => ['attempts' => 5, 'attempts_per_address' => 50, 'wait_minutes' => 5],
    // Opening the same file again by the same person within this many minutes is not logged again (a record page
    // loads every photo, so each visit would otherwise add a row per photo). Downloads are always logged.
    'activity' => ['view_repeat_minutes' => 30],
    // Campus name => code, used once to give the six campuses their stable `code` (migration and seeder). After that the
    // code, not the name, drives reference codes (BAL-2026-001) and map colours, so a campus can be renamed safely.
    'campus_prefixes' => ['Main' => 'MAIN', 'Balilihan' => 'BAL', 'Bilar' => 'BIL', 'Calape' => 'CAL', 'Candijay' => 'CAN', 'Clarin' => 'CLA'],
    // Pin colours on the map, by campus code. Unknown campuses, and pins mixing several campuses, use the neutral colour.
    'campus_colours' => ['MAIN' => '#3A3272', 'BAL' => '#0F7A52', 'BIL' => '#2B5CAB', 'CAL' => '#B25E09', 'CAN' => '#8E3B8C', 'CLA' => '#127C86'],
    'campus_colour_neutral' => '#47445F',
    // The map shows Bohol only. `outline` is NOT an administrative boundary: it is a polygon drawn through open sea
    // around the province and its islands, and everything outside it is covered with the `sea` colour (OSM's water).
    // `bounds` is the box around the outline and limits panning and zooming out. Every municipality lies inside the outline.
    'map' => [
        'centre' => [9.82, 124.15],
        'zoom' => 10,
        'sea' => '#aad3df',
        'bounds' => ['sw' => [9.45, 123.68], 'ne' => [10.32, 124.74]],
        'outline' => [
            [9.45, 123.68], [9.45, 124.72], [9.95, 124.74], [10.15, 124.72], [10.30, 124.60], [10.32, 124.25],
            [10.22, 124.10], [10.12, 123.95], [10.02, 123.85], [9.90, 123.72], [9.80, 123.70],
        ],
    ],
    'code' => ['format' => '{PREFIX}-{YEAR}-{SEQ}', 'seq_digits' => 3, 'assign_on' => 'publish'], // or 'draft'
    // In the current school year, a campus or department with nothing completed for this many days is "quiet".
    'tracking' => ['quiet_days' => 60],
    'earliest_date' => '1980-01-01', // services before this are taken for a typing mistake (0206 for 2026)
    'draft' => ['required' => ['report_file', 'title']],
    'publish' => ['required' => ['title', 'category_id', 'department_id', 'municipality_id', 'barangay_ids', 'start_date', 'end_date', 'beneficiaries', 'sector_ids', 'narrative', 'report_file']],
    'files' => ['max_mb' => 20, 'types' => ['pdf', 'docx', 'xlsx', 'jpg', 'jpeg', 'png', 'webp'], 'report_types' => ['pdf', 'docx', 'jpg', 'jpeg', 'png'], 'max_photos' => 15, 'photo_types' => ['jpg', 'jpeg', 'png', 'webp']],
    // Phone scanning (docs/superpowers/specs/2026-12-14-phone-scan-design.md). `phone_url` is the base of the QR link.
    'scan' => [
        'phone_url' => env('PHONE_SCAN_URL', env('APP_URL')),
        'open_minutes' => 15,   // time to first open the link
        'phone_minutes' => 60,  // from claiming the link, the phone may send pages
        'keep_hours' => 24,     // from creation, the form may still use the pages
        'max_pages' => 30,
        'page_max_px' => 2400,   // long edge: about 200 dots per inch on A4, as office scanners do
        'page_max_kb' => 15360, // raw upload limit per page
    ],
    // ability => roles. The "own campus" and "own department" limits are applied by the policies and scopes, not here.
    'role_labels' => ['president' => 'University President', 'extension_director' => 'Extension Director', 'department_uploader' => 'Department Uploader', 'campus_director' => 'Campus Director'],
    'permissions' => [
        'view_published'   => ['president', 'extension_director', 'department_uploader', 'campus_director'],
        'view_drafts'      => ['extension_director', 'department_uploader'],
        'create'           => ['extension_director', 'department_uploader'],
        'edit_draft'       => ['extension_director', 'department_uploader'],
        'edit_published'   => ['extension_director', 'department_uploader'],
        'publish'          => ['extension_director', 'department_uploader'],
        'discard_draft'    => ['extension_director', 'department_uploader'],
        'delete_published' => ['president'],
        'view_deleted'     => ['president'],
        'manage_users'     => ['president'],
        'manage_reference' => ['president'],
        'view_activity'    => ['president'],
        'manage_targets'   => ['president'],
        'manage_department_targets' => ['extension_director'], // own campus only
        'view_tracking'    => ['president', 'extension_director', 'department_uploader', 'campus_director'],
    ],
    'app_switcher' => [/* ['name' => 'Procurement', 'url' => '#'], ['name' => 'Alumni Connect', 'url' => '#'] */],
    'footer' => ['social' => [/* ['name' => 'Facebook', 'url' => 'https://www.facebook.com/...'] */], 'developers' => 'EXTRACK team'],
];
