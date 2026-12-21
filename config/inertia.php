<?php
// Halaman Inertia proyek ini di resources/js/Pages/*.jsx (bukan bawaan paket).
return [
    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [resource_path('js/Pages')],
        'extensions' => ['jsx', 'js'],
    ],
    'testing' => [
        'ensure_pages_exist' => true,
    ],
];
