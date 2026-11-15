<?php

/*
| Upload limits per module.
|
| CONFIRMED by the project owner on 16 Nov 2026 (storyboard listed "exact per-module file limits" as an open
| implementation decision; these values were reviewed and kept as-is).
| MIME types are checked on the server from the
| file contents (finfo), never from the client-supplied name or header.
*/

return [
    'storage_disk' => 'local', // storage/app/private — never publicly served

    /*
    | Retention (decided 16 Nov 2026): TEMPORARY data only is removed after
    | 7 days — read notifications, expired sessions and orphaned upload files
    | that no record references. Proposals, reviews, reports, letterheads,
    | registrations, accounts and audit logs are NOT deleted.
    | Run by `php artisan portal:prune-temporary` (scheduled daily).
    */
    /*
    | Event proposal categories (Journey 2 form). CONFIRMED 16 Nov 2026.
    */
    'proposal_categories' => [
        'Academic', 'Community Service', 'Sports', 'Religious', 'Cultural',
        'Entrepreneurship', 'Leadership', 'Welfare', 'Other',
    ],

    /*
    | Minimum notice for an event proposal (CONFIRMED 16 Nov 2026): the event date
    | must be at least this many campus days after the day of (re)submission.
    */
    'proposal_min_notice_days' => 14,

    'retention' => [
        'temporary_days' => 7,
    ],

    'uploads' => [
        'proposal' => [
            'mimes' => [
                'application/pdf' => 'pdf',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            ],
            'max_kb' => 10240,
            'max_files' => 1,
        ],
        'e_aduan' => [
            'mimes' => [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'application/pdf' => 'pdf',
            ],
            'max_kb' => 5120,
            'max_files' => 3,
        ],
        'letterhead_request' => [
            'mimes' => [
                'application/pdf' => 'pdf',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
            ],
            'max_kb' => 5120,
            'max_files' => 2,
        ],
        // The issued official letter (letterhead_requests.file_path).
        'letterhead_issued' => [
            'mimes' => ['application/pdf' => 'pdf'],
            'max_kb' => 10240,
            'max_files' => 1,
        ],
    ],
];
