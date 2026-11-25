<?php

/*
 * Utilisé uniquement par RequestPickupConcurrencyTest : un processus PHP séparé qui réserve un créneau.
 * Arguments : client_id date slot start_at(microtime) pause_ms
 * Tous les processus attendent start_at pour partir ensemble, puis font une pause entre le comptage
 * et l'insertion (pendant qu'ils tiennent le verrou) pour rendre la course certaine.
 */

use App\Actions\RequestPickup;
use App\Enums\Slot;
use App\Models\Client;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $clientId, $date, $slot, $startAt, $pauseMs] = $argv;

RequestPickup::$afterCapacityCheck = fn () => usleep((int) $pauseMs * 1000);
$client = Client::findOrFail((int) $clientId);

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    app(RequestPickup::class)->handle($client, CarbonImmutable::parse($date), Slot::from($slot));
    echo 'OK';
} catch (ValidationException $e) {
    echo 'REFUSE: '.$e->errors()['when'][0];
}
