<?php

return [
    // Keep the public tenant explicit so another tenant is never exposed by default.
    'public_tenant_id' => env('MADRASA_PUBLIC_TENANT_ID'),
    // With a public madrasa configured, its website is also the home page (/) and
    // the software sales page is at /software. False keeps the sales page at /.
    'site_is_home' => env('MADRASA_SITE_IS_HOME', true),
    // The platform's main domain, such as "example.com". Each madrasa is then also
    // at name.example.com, and at a verified domain of its own. Empty: only /m/name.
    'domain' => env('PLATFORM_DOMAIN'),
    'roll_number_prefix' => env('MADRASA_ROLL_NUMBER_PREFIX', 'R'),
    'roll_number_format' => env('MADRASA_ROLL_NUMBER_FORMAT', '{prefix}-{session}-{class}-{sequence}'),
    'roll_number_digits' => env('MADRASA_ROLL_NUMBER_DIGITS', 4),
    // Set to true to allow demo data generation/removal on a production server.
    'allow_demo_on_production' => env('ALLOW_DEMO_ON_PRODUCTION', false),
    // Wifaq ul Madaris al-Arabia darjas in teaching order, with what its 1447
    // online admission guide asks for. Read the guide again each year:
    // https://www.wifaqulmadaris.org/downloads/OnlineAdmissionProcess_1447.pdf
    //   register: who may be admitted here before having a registration number.
    //   photo:    boys paste a photo on the list. Girls' photos are never asked.
    //   attach:   copies sent to the Wifaq office with the list.
    'wifaq_levels' => [
        'hifz' => ['register' => 'all', 'photo' => true, 'attach' => 'bForm'],
        'tajweed_huffaz' => ['register' => 'all', 'photo' => true, 'attach' => 'hifzSanad'],
        'tajweed_ulama' => [],
        'mutawassitah' => ['register' => 'all', 'photo' => true, 'attach' => 'bForm'],
        'oola' => ['register' => 'all', 'photo' => true, 'attach' => 'bFormMiddle'],
        'sanawiya_ammah' => [],
        'khassa_1' => ['register' => 'female', 'attach' => 'bFormGirls'],
        'khassa_2' => [],
        'aliya_1' => ['photo' => true],
        'aliya_2' => [],
        'alamiya_1' => [],
        'alamiya_2' => [],
        'dirasat_1' => ['register' => 'all', 'photo' => true],
        'dirasat_2' => [],
    ],
    // A deleted madrasa keeps its records for at least this many days. Nothing is
    // erased by itself when they are over; the platform's owner decides that on its page.
    'deleted_keep_days' => 90,
    'finance' => [
        // The largest single amount accepted, in whole rupees: ten crore.
        'max_amount' => 100_000_000,
        // The day of the month a challan is due until the madrasa sets its own.
        'due_day' => 10,
    ],
];
