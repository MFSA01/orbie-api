<?php

return [

    // Base URL of the web app, used to build share links.
    'frontend_url' => rtrim(explode(',', env('FRONTEND_URLS', 'http://localhost:5173'))[0], '/'),

    // Lifetime of signed thumbnail URLs, in minutes. Public ones expire soon after a share is revoked.
    'thumbnail_ttl' => [
        'owner' => 60,
        'public' => 10,
    ],

];
