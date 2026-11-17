<?php

/*
| Cross-origin resource sharing. The portal is a server-rendered website with no API, so no path
| sends CORS headers. (Laravel's default allowed any origin on api/*; the HTTPS scan on staging,
| 17 Nov 2026, reported Access-Control-Allow-Origin: * on a non-existent /api/ path.)
*/
return [
    'paths' => [],
    'allowed_methods' => [],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => [],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
