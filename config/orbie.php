<?php

return [

    // Base URL of the web app, used to build share links.
    'frontend_url' => rtrim(explode(',', env('FRONTEND_URLS', 'http://localhost:5173'))[0], '/'),

    // When true, a new email/password account must verify its address before it can sign in,
    // and re-registering an unverified address re-verifies it. When false, registration signs
    // the new account straight in and refuses any address that is already taken.
    'email_verification' => filter_var(env('AUTH_EMAIL_VERIFICATION', true), FILTER_VALIDATE_BOOLEAN),

    // Lifetime of signed thumbnail URLs, in minutes. Public ones expire soon after a share is revoked.
    'thumbnail_ttl' => [
        'owner' => 60,
        'public' => 10,
    ],

];
