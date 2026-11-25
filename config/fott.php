<?php

// Réglages techniques FOTT. Les règles métier (prix, capacités…) sont en base : table « settings ».
return [
    // Mot de passe des comptes bureau créés par DemoSeeder (local uniquement).
    'demo_staff_password' => env('DEMO_STAFF_PASSWORD'),

    // « Retrouver mon espace » : code à 6 chiffres.
    'login_code' => [
        'ttl_minutes' => 15,
        'max_attempts' => 5,
    ],
];
