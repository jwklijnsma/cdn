<?php

$list = fn (string $key, string $default = '') => array_values(array_filter(array_map('trim', explode(',', (string) env($key, $default)))));

return [
    'name' => env('CDN_NAME', 'CDN Control'),
    'version' => env('APP_VERSION', 'dev'),

    // Sign-in hardening.
    'require_2fa' => (bool) env('CDN_REQUIRE_2FA', false),
    'password_min' => (int) env('CDN_PASSWORD_MIN', 12),

    'powerdns' => [
        // Base URL of the PowerDNS Authoritative HTTP API, e.g. http://powerdns:8081
        'url' => rtrim((string) env('CDN_PDNS_URL', ''), '/'),
        'key' => env('CDN_PDNS_API_KEY'),
        'server' => env('CDN_PDNS_SERVER', 'localhost'),
        'timeout' => (int) env('CDN_PDNS_TIMEOUT', 10),
        // The names of your authoritative servers, as registered at the registrar.
        'nameservers' => $list('CDN_NAMESERVERS', 'ns1.example.net,ns2.example.net'),
        // True when PowerDNS has a GeoIP database (geoip backend): enables geo steering.
        'geoip' => (bool) env('CDN_GEOIP', false),
    ],

    'edge' => [
        // Seconds between two syncs of an edge agent.
        'interval' => (int) env('CDN_EDGE_INTERVAL', 15),
        // A node that has not synced for this long is shown as offline.
        'offline_after' => (int) env('CDN_EDGE_OFFLINE_AFTER', 90),
        // URL the agents use to reach this control server (shown in the install instructions).
        'control_url' => rtrim((string) env('CDN_CONTROL_URL', env('APP_URL', 'http://localhost:8080')), '/'),
        'image' => env('CDN_EDGE_IMAGE', 'ghcr.io/jwklijnsma/cdn-edge:latest'),
    ],
];
