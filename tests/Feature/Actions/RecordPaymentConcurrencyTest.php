<?php

namespace Tests\Feature\Actions;

use App\Models\Payment;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

/** Double clic sur « Reçu » : un seul paiement. MySQL uniquement (vrais processus parallèles). */
#[Group('mysql')]
class RecordPaymentConcurrencyTest extends TestCase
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

    public function test_two_simultaneous_payments_of_the_same_subscription_create_only_one(): void
    {
        $this->seedSettings();
        $sub = $this->unpaidClient()->subscriptions()->sole();
        $staff = Staff::factory()->create();

        $startAt = microtime(true) + 2.0;
        $outputs = collect(range(1, 2))->map(fn () => tap(new Process(
            [PHP_BINARY, base_path('tests/Support/concurrent_payment.php'), (string) $staff->id, (string) $sub->id, (string) $sub->price, (string) $startAt, '400'],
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
        $this->assertSame(1, $outputs->filter(fn ($o) => $o === 'REFUSE: Cet abonnement n’est pas en attente de paiement.')->count(), $outputs->implode(' | '));
        $this->assertSame(1, Payment::count());
    }
}
