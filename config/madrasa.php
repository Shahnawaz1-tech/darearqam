<?php

return [
    // Keep the public tenant explicit so another tenant is never exposed by default.
    'public_tenant_id' => env('MADRASA_PUBLIC_TENANT_ID'),
    // With a public madrasa configured, its website is also the home page (/) and
    // the software sales page is at /software. False keeps the sales page at /.
    'site_is_home' => env('MADRASA_SITE_IS_HOME', true),
    'roll_number_prefix' => env('MADRASA_ROLL_NUMBER_PREFIX', 'R'),
    'roll_number_format' => env('MADRASA_ROLL_NUMBER_FORMAT', '{prefix}-{session}-{class}-{sequence}'),
    'roll_number_digits' => env('MADRASA_ROLL_NUMBER_DIGITS', 4),
    // Set to true to allow demo data generation/removal on a production server.
    'allow_demo_on_production' => env('ALLOW_DEMO_ON_PRODUCTION', false),
];
