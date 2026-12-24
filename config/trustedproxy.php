<?php

return [

    // Read by Laravel's TrustProxies middleware. Null trusts nobody, so X-Forwarded-* headers are ignored.
    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
