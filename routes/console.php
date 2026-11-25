<?php

use App\Models\LoginCode;
use Illuminate\Support\Facades\Schedule;

// Tâches planifiées (cron : * * * * * php artisan schedule:run).

// Codes de connexion : la copie lisible par le bureau disparaît dès que le code n'est plus valable.
Schedule::call(fn () => LoginCode::purgeReadableCodes())
    ->name('login-codes:purge-readable')
    ->everyMinute()
    ->withoutOverlapping();
