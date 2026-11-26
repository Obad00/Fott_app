<?php

namespace Tests\Feature\Actions;

use App\Enums\CycleStep;
use App\Enums\Slot;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\Cycle;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

/** Deux « Étape suivante » simultanées sur le même passage : une seule étape. MySQL uniquement. */
#[Group('mysql')]
class AdvanceCycleStepConcurrencyTest extends TestCase
{
    use FottFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Test de concurrence : MySQL uniquement.');
        }
        $this->artisan('migrate:fresh')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $this->artisan('migrate:fresh');
        }
        parent::tearDown();
    }

    public function test_two_simultaneous_next_steps_move_the_laundry_only_once(): void
    {
        $this->seedSettings();
        $client = $this->activeClient(now()->toDateString());
        $cycle = Cycle::create([
            'client_id' => $client->id, 'subscription_id' => $client->subscriptions()->first()->id,
            'pickup_date' => now()->toDateString(), 'slot' => Slot::Morning, 'step' => CycleStep::PickedUp,
            'courier_id' => Courier::factory()->create()->id, 'weight_kg' => 10, 'weighed_kg' => 10, 'picked_up_at' => now(),
        ]);
        $staff = Staff::factory()->create();

        $startAt = microtime(true) + 2.0;
        $outputs = collect(range(1, 2))->map(fn () => tap(new Process(
            [PHP_BINARY, base_path('tests/Support/concurrent_step.php'), (string) $staff->id, (string) $cycle->id, 'recupere', (string) $startAt, '400'],
            base_path(),
            ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::getDatabaseName()],
            null,
            30,
        ))->start())->map(function (Process $p) {
            $p->wait();
            $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());

            return trim($p->getOutput());
        });

        $this->assertSame(1, $outputs->filter(fn ($o) => $o === 'OK')->count(), $outputs->implode(' | '));
        $this->assertSame(1, $outputs->filter(fn ($o) => str_starts_with($o, 'REFUSE: '.$cycle->reference.' a déjà changé d’étape'))->count(), $outputs->implode(' | '));
        $this->assertSame(CycleStep::AtLaundry, $cycle->fresh()->step);
        $this->assertSame(1, AuditLog::where('subject_type', 'cycle')->where('subject_id', $cycle->id)->where('action', 'Au lavage')->count());
    }
}
