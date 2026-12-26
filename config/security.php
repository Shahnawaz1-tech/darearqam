<?php

return [
    // Answer only at the address in APP_URL (with or without www), at PLATFORM_DOMAIN and at the
    // addresses of madrasas. Any other name gets "not found", so nobody can put a name of their
    // own into the links this server writes and emails. Off on a developer's computer.
    'known_hosts_only' => (bool) env('KNOWN_HOSTS_ONLY', env('APP_ENV', 'production') !== 'local'),

    // What a page may load and where its forms may go; see App\Support\ContentPolicy.
    // "on", "report" (the browser only writes in its console what it would refuse) or "off".
    'content_policy' => env('CONTENT_SECURITY_POLICY', 'on'),

    // How long a browser that came over https refuses plain http. Never sent over http.
    'https_only_seconds' => (int) env('HTTPS_ONLY_SECONDS', 60 * 60 * 24 * 180),
];
