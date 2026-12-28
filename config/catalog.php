<?php

return [

    // "database" serves the catalog managed in /admin; "manifest" reads the golden fixture and needs no database.
    'source' => env('CATALOG_SOURCE', 'database'),

    // The catalog built into the frontend. Its validator accepts nothing that differs structurally.
    'fixtures' => [
        'manifest' => base_path('docs/fixtures/real-assets-v1_manifest.json'),
        'starter' => base_path('docs/fixtures/real-assets-v1_starter_v3.json'),
        'checksums' => base_path('docs/fixtures/detached-checksums-wp1.json'),
    ],

    // Seconds, for the server cache and for browsers.
    'cache_ttl' => 300,

    'glb_max_bytes' => 2 * 1024 * 1024,

    // Product pictures copied from the frontend by catalog:sync-photos. Tests point this at a temp folder.
    'photos_path' => env('CATALOG_PHOTOS_PATH', public_path('foto-produk')),

];
