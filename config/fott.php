<?php

// Réglages techniques FOTT. Les règles métier (prix, capacités…) sont en base : table « settings ».
return [
    // Mot de passe des comptes bureau créés par DemoSeeder (local uniquement).
    'demo_staff_password' => env('DEMO_STAFF_PASSWORD'),

    // Mot de passe de départ des membres du bureau créés par StaffSeeder. Vide = un mot de passe aléatoire par compte, affiché une fois.
    'staff_initial_password' => env('STAFF_INITIAL_PASSWORD'),

    // Paiement de l'abonnement : lien marchand Wave montré au client après l'inscription.
    'wave_payment_url' => env('WAVE_PAYMENT_URL', 'https://pay.wave.com/m/M_sn_Ui_PWEw3C_I5/c/sn/'),

    // Mot de passe des clients : longueur minimale.
    'client_password_min' => 8,

    // HSTS (production) : durée en secondes. 1 semaine au départ ; 31536000 (1 an) après un mois sans incident de certificat.
    'hsts_max_age' => (int) env('HSTS_MAX_AGE', 604800),

    // Proxy ou CDN de l'hébergeur devant l'application (IP séparées par des virgules, ou *). Vide = aucun.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // « Retrouver mon espace » : code à 6 chiffres.
    'login_code' => [
        'ttl_minutes' => 15,
        'max_attempts' => 5,
    ],

    /*
     * Limites de débit (inscription, demande et vérification du code). Voir App\Support\Throttle.
     * La limite principale est PAR NUMÉRO. Celle par IP est large : au Sénégal, beaucoup d'abonnés
     * mobiles sortent par la même IP publique (CGNAT des opérateurs). Pas de plafond journalier par IP.
     */
    'rate_limits' => [
        'per_phone' => ['max' => 3, 'minutes' => 10],
        'per_ip_per_minute' => 10,
        'per_ip_per_hour' => 100,
        // Connexion du bureau : 5 échecs par numéro en 15 minutes (les réussites ne comptent pas).
        'staff_login' => ['max' => 5, 'minutes' => 15],
        // Connexion client : idem.
        'client_login' => ['max' => 5, 'minutes' => 15],
    ],
];
