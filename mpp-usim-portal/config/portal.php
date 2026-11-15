<?php

/*
| Upload limits per module.
|
| PROVISIONAL: the storyboard leaves "exact per-module file limits" as an open
| implementation decision. These values are placeholders to confirm with the
| supervisor/MPP before release. MIME types are checked on the server from the
| file contents (finfo), never from the client-supplied name or header.
*/

return [
    'storage_disk' => 'local', // storage/app/private — never publicly served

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
