<?php

/*
 * Utilisé uniquement par RecordPaymentConcurrencyTest : un processus PHP séparé qui enregistre un paiement.
 * Arguments : staff_id subscription_id amount start_at(microtime) pause_ms
 */

use App\Actions\RecordPayment;
use App\Enums\PaymentMethod;
use App\Models\Staff;
use App\Models\Subscription;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $staffId, $subId, $amount, $startAt, $pauseMs] = $argv;

RecordPayment::$afterChecks = fn () => usleep((int) $pauseMs * 1000);
$staff = Staff::findOrFail((int) $staffId);
$sub = Subscription::findOrFail((int) $subId);

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    app(RecordPayment::class)->handle($staff, $sub, (int) $amount, PaymentMethod::Wave);
    echo 'OK';
} catch (ValidationException $e) {
    echo 'REFUSE: '.collect($e->errors())->flatten()->first();
}
