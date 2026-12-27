<?php

// The command server:watch, which tells the platform's owners when something breaks.
return [
    // Its notes. Not in the database, because that can be what broke.
    'folder' => env('APP_ENV') === 'testing' ? null : storage_path('framework/watch'),
];
