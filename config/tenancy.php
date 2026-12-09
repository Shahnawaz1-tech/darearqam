<?php

return [
    'platform_admin_emails' => array_filter(array_map(
        'strtolower',
        array_map('trim', explode(',', env('TENANCY_PLATFORM_ADMIN_EMAILS', ''))),
    )),
];
