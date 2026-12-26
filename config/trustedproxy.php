<?php

return [
    // The address of the proxy or load balancer in front of this server, several with commas.
    // It tells us the visitor's own address and whether they came over https; from anyone else
    // that is not believed. "*" only when nobody can reach this server around the proxy.
    // Empty: visitors come straight to this server.
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
