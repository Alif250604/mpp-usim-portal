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

    /*
    | Letterhead templates a student can request (Journey 3 form).
    | CONFIRMED 16 Nov 2026: two types only. Keys are stored; labels are shown.
    */
    'letterhead_templates' => [
        'general' => 'General official letter',
        'sponsorship' => 'Sponsorship request',
    ],

    /*
    | Minimum notice for a letterhead (CONFIRMED 16 Nov 2026): the date needed must
    | be at least this many WORKING days (Monday–Friday, Malaysia time) after the
    | day of the request. Public holidays are not counted separately.
    */
    'letterhead_min_notice_working_days' => 3,

    /** Reason labels shown to administrators for letterhead rejection (codes stored in audit only). */
    'letterhead_reject_reasons' => [
        'incomplete' => 'Request is incomplete',
        'not_eligible' => 'Not eligible for an MPP letterhead',
        'insufficient_time' => 'Not enough time before the date needed',
        'duplicate' => 'Duplicate request',
        'other' => 'Other',
    ],

    /*
    | E-Aduan categories (Journey 6 form). CONFIRMED 16 Nov 2026: short list of 5.
    */
    'e_aduan_categories' => [
        'Facilities', 'Safety and security', 'Student welfare', 'Feedback and suggestions', 'Other',
    ],

    /** Labels for closing a report without resolving it (codes stored in audit only). */
    'e_aduan_close_reasons' => [
        'duplicate' => 'Duplicate of another report',
        'invalid' => 'Invalid or not enough information',
        'out_of_scope' => 'Outside the MPP\'s scope',
        'other' => 'Other',
    ],

    /*
    | Cumulative upload limits (review 17 Nov 2026, storage exhaustion).
    |
    | Mechanism decided 17 Nov 2026; sizes agreed with the supervisor 17 Nov 2026:
    |   PORTAL_UPLOAD_QUOTA_KB    default 204800 (200 MB): total stored files one account may
    |                             upload (all modules, every version; reused copies on
    |                             resubmission count but are never refused). About 13
    |                             maximum-size submissions (the largest, E-Aduan, is 3 x 5 MB).
    |   PORTAL_MIN_FREE_DISK_KB   default 5242880 (5 GB): refuse new files when the server
    |                             would have less free space than this.
    | Set either to null in .env to switch it off; lower the allowance on a small server disk.
    | Administrator-issued letterhead PDFs are not counted against any account.
    */
    /*
    | E-mail copies of in-app notifications (thesis: SMTP mail service for e-mail notifications).
    | Sent through the MAIL_* settings, queued on QUEUE_CONNECTION after the action commits;
    | a queue worker (php artisan queue:work) must be running for queued e-mail to go out.
    | Set PORTAL_EMAIL_NOTIFICATIONS=false to keep in-app notifications only.
    */
    'email_notifications' => (bool) env('PORTAL_EMAIL_NOTIFICATIONS', true),

    /*
    | Sign-in confirmation e-mail after every successful sign-in, with the time, device and
    | IP address (decided by the researcher, 18 Nov 2026). Queued like notification e-mails.
    */
    'sign_in_alerts' => (bool) env('PORTAL_SIGN_IN_ALERTS', true),

    /*
    | E-mails the MPP sends about announcements and volunteer programs (decision 30, 24 Nov 2026).
    | Gmail allows about 500 e-mails a day for the whole account; the cap leaves room for the
    | portal's other e-mails. What is over the cap waits until the next day (Malaysia time).
    */
    'broadcast' => [
        'daily_cap' => (int) env('PORTAL_BROADCAST_DAILY_CAP', 400),
    ],

    'quota' => [
        'per_account_kb' => env('PORTAL_UPLOAD_QUOTA_KB', 204800),
        'min_free_disk_kb' => env('PORTAL_MIN_FREE_DISK_KB', 5242880),
    ],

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
        // Poster image of a volunteer program or an announcement (decided by the researcher,
        // 17 Nov 2026). Images only, shown inline; never SVG (it can carry script).
        // Optional student profile picture (decided by the researcher, 19 Nov 2026).
        'avatar' => [
            'mimes' => [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ],
            'max_kb' => 2048,
            'max_files' => 1,
        ],
        'poster' => [
            'mimes' => [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ],
            'max_kb' => 5120,
            'max_files' => 1,
        ],
        // Signed approval document attached to an approved proposal decision (decided by the
        // researcher, 17 Nov 2026). PDF, or a scan as JPEG/PNG.
        'proposal_decision' => [
            'mimes' => [
                'application/pdf' => 'pdf',
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
            ],
            'max_kb' => 10240,
            'max_files' => 1,
        ],
        // The issued official letter (letterhead_requests.file_path).
        'letterhead_issued' => [
            'mimes' => ['application/pdf' => 'pdf'],
            'max_kb' => 10240,
            'max_files' => 1,
        ],
        // Official forms, formats and letter templates that students download (template_documents),
        // decision 29, 23 Nov 2026: Word (.docx) only, so students can fill them in.
        'template_document' => [
            'mimes' => [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            ],
            'max_kb' => 10240,
            'max_files' => 1,
        ],
    ],
];
