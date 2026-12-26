<?php

return [
    // Whether a madrasa may have a database of its own; see docs/SEPARATE_DATABASES.md. Set to true
    // before the first one gets it, and never back while one has it.
    'own_databases' => (bool) env('MADRASA_OWN_DATABASES', false),

    'platform_admin_emails' => array_filter(array_map(
        'strtolower',
        array_map('trim', explode(',', env('TENANCY_PLATFORM_ADMIN_EMAILS', ''))),
    )),
];
