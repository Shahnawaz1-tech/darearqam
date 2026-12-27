<?php

/*
| Addresses of the payment gateways. The keys are not here: the platform owner
| types them on the page "Payment accounts", where they are stored encrypted.
| Change an address only when the gateway's own guide gives another one.
*/
return [
    'safepay' => [
        'test' => env('SAFEPAY_TEST_URL', 'https://sandbox.api.getsafepay.com'),
        'live' => env('SAFEPAY_LIVE_URL', 'https://api.getsafepay.com'),
        // The page where the card is typed. For tests it is on the same host as the rest.
        'live_page' => env('SAFEPAY_LIVE_PAGE_URL', 'https://getsafepay.com'),
    ],
    'jazzcash' => [
        'test' => env('JAZZCASH_TEST_URL', 'https://sandbox.jazzcash.com.pk'),
        'live' => env('JAZZCASH_LIVE_URL', 'https://payments.jazzcash.com.pk'),
    ],
    'easypaisa' => [
        'test' => env('EASYPAISA_TEST_URL', 'https://easypaystg.easypaisa.com.pk'),
        'live' => env('EASYPAISA_LIVE_URL', 'https://easypay.easypaisa.com.pk'),
    ],
];
