<?php

use App\Models\Client;
use App\Models\Staff;

return [

    /*
    |--------------------------------------------------------------------------
    | Deux espaces, deux guards
    |--------------------------------------------------------------------------
    |
    | « client » : clients abonnés, téléphone + mot de passe (/connexion), session longue. Connexion
    |              possible une fois un abonnement payé. Code à 6 chiffres désactivé pour l'instant.
    | « staff »  : bureau FOTT, téléphone + mot de passe (/bureau).
    | V2 : un guard « courier » (et une route /api) pour l'application livreur.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'client'),
        'passwords' => null,
    ],

    'guards' => [
        'client' => [
            'driver' => 'session',
            'provider' => 'clients',
            // Session longue du client (« se souvenir de ce téléphone ») : 12 mois, en minutes.
            'remember' => (int) env('CLIENT_REMEMBER_DAYS', 365) * 24 * 60,
        ],
        'staff' => [
            'driver' => 'session',
            'provider' => 'staff',
        ],
    ],

    'providers' => [
        'clients' => [
            'driver' => 'eloquent',
            'model' => Client::class,
        ],
        'staff' => [
            'driver' => 'eloquent',
            'model' => Staff::class,
        ],
    ],

    // Pas de réinitialisation par e-mail : l'administrateur change le mot de passe dans Réglages › Équipe.
    'passwords' => [],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
