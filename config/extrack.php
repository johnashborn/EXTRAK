<?php

return [
    'demo' => env('APP_DEMO', false),
    'report_reader' => env('EXTRACK_REPORT_READER', 'null'),   // later: 'template'
    'auth_provider' => env('AUTH_PROVIDER', 'local'),          // later: 'zitadel'
    'invite_days' => 7,
    'campus_prefixes' => ['Main' => 'MAIN', 'Balilihan' => 'BAL', 'Bilar' => 'BIL', 'Calape' => 'CAL', 'Candijay' => 'CAN', 'Clarin' => 'CLA'],
    // Pin colours on the map, by campus name. Unknown campuses, and pins mixing several campuses, use the neutral colour.
    'campus_colours' => ['Main' => '#3A3272', 'Balilihan' => '#0F7A52', 'Bilar' => '#2B5CAB', 'Calape' => '#B25E09', 'Candijay' => '#8E3B8C', 'Clarin' => '#127C86'],
    'campus_colour_neutral' => '#47445F',
    // The map shows Bohol only: the province and its outlying islands. Every municipality in database/data lies inside.
    'map' => ['centre' => [9.82, 124.15], 'zoom' => 10, 'bounds' => ['sw' => [9.45, 123.65], 'ne' => [10.30, 124.70]]],
    'code' => ['format' => '{PREFIX}-{YEAR}-{SEQ}', 'seq_digits' => 3, 'assign_on' => 'publish'], // or 'draft'
    'draft' => ['required' => ['report_file', 'title']],
    'publish' => ['required' => ['title', 'category_id', 'municipality_id', 'barangay_ids', 'start_date', 'end_date', 'beneficiaries', 'sector_ids', 'narrative', 'report_file']],
    'files' => ['max_mb' => 20, 'types' => ['pdf', 'docx', 'xlsx', 'jpg', 'jpeg', 'png', 'webp'], 'report_types' => ['pdf', 'docx', 'jpg', 'jpeg', 'png'], 'max_photos' => 15, 'photo_types' => ['jpg', 'jpeg', 'png', 'webp']],
    // ability => roles. "own campus" limits are applied by the policies, not here.
    'role_labels' => ['president' => 'University President', 'campus_uploader' => 'Campus Uploader', 'campus_director' => 'Campus Director'],
    'permissions' => [
        'view_published'   => ['president', 'campus_uploader', 'campus_director'],
        'view_drafts'      => ['campus_uploader'],
        'create'           => ['campus_uploader'],
        'edit_draft'       => ['campus_uploader'],
        'edit_published'   => ['campus_uploader'],
        'publish'          => ['campus_uploader'],
        'discard_draft'    => ['campus_uploader'],
        'delete_published' => ['president'],
        'manage_users'     => ['president'],
        'manage_reference' => ['president'],
        'view_activity'    => ['president'],
    ],
    'app_switcher' => [/* ['name' => 'Procurement', 'url' => '#'], ['name' => 'Alumni Connect', 'url' => '#'] */],
    'footer' => ['social' => [/* ['name' => 'Facebook', 'url' => 'https://www.facebook.com/...'] */], 'developers' => 'EXTRACK team'],
];
