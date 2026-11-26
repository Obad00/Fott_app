<?php

/*
 * Utilisé uniquement par AdvanceCycleStepConcurrencyTest : un processus PHP séparé qui clique « Étape suivante ».
 * Arguments : staff_id cycle_id from start_at(microtime) pause_ms
 */

use App\Actions\AdvanceCycleStep;
use App\Enums\CycleStep;
use App\Models\Cycle;
use App\Models\Staff;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $staffId, $cycleId, $from, $startAt, $pauseMs] = $argv;

AdvanceCycleStep::$afterChecks = fn () => usleep((int) $pauseMs * 1000);
$staff = Staff::findOrFail((int) $staffId);
$cycle = Cycle::findOrFail((int) $cycleId);

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    app(AdvanceCycleStep::class)->handle($staff, $cycle, CycleStep::from($from));
    echo 'OK';
} catch (ValidationException $e) {
    echo 'REFUSE: '.collect($e->errors())->flatten()->first();
}
