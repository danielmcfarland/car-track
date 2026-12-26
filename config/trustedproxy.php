<?php

return [

    // Proxies whose X-Forwarded-* headers are believed: a comma-separated list
    // of IPs/CIDRs, or "*" for any. Defaults to private networks, which covers
    // a reverse proxy on the same host or Docker network.
    'proxies' => env('TRUSTED_PROXIES') ?: 'private_ranges',

];
