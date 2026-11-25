<?php

use App\Actions\ExpireSubscriptions;
use App\Models\LoginCode;
use Illuminate\Support\Facades\Schedule;

// Tâches planifiées (cron : * * * * * php artisan schedule:run).

// Codes de connexion : la copie lisible par le bureau disparaît dès que le code n'est plus valable.
Schedule::call(fn () => LoginCode::purgeReadableCodes())
    ->name('login-codes:purge-readable')
    ->everyMinute()
    ->withoutOverlapping();

// Abonnements dont la date « payé jusqu'au » est passée : statut « expire » (chaque nuit, heure de Dakar).
Schedule::call(fn () => app(ExpireSubscriptions::class)->handle())
    ->name('subscriptions:expire')
    ->dailyAt('00:05')
    ->withoutOverlapping();
