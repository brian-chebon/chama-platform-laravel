<?php

declare(strict_types=1);

return [
    // Where uploaded group documents live (SPEC §9): a private disk, local in development and S3 in production. Files
    // are only ever served through the download route, which checks membership.
    'disk' => env('DOCUMENTS_DISK', 'local'),

    // The largest upload, in kilobytes.
    'max_kb' => (int) env('DOCUMENTS_MAX_KB', 10_240),
];
