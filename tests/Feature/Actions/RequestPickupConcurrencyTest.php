<?php

namespace Tests\Feature\Actions;

use App\Enums\Slot;
use App\Models\Cycle;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

/**
 * Deux réservations simultanées ne dépassent pas « slot_capacity ».
 * Vrais processus parallèles, donc données réellement commitées : MySQL uniquement
 * (SQLite en mémoire n'est pas partagé et ignore lockForUpdate).
 * Lancer : DB_CONNECTION=mysql DB_DATABASE=fott_test php artisan test --group=mysql
 */
#[Group('mysql')]
class RequestPickupConcurrencyTest extends TestCase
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
            $this->artisan('migrate:fresh'); // base propre pour les autres tests
        }
        parent::tearDown();
    }

    /**
     * Lance une réservation par élément de $requests ([client_id, Slot]) dans des processus PHP séparés,
     * qui partent au même instant et font une pause de 400 ms en tenant les verrous.
     *
     * @param  list<array{0: int, 1: Slot}>  $requests
     * @return list<string> sorties : « OK » ou « REFUSE: <message> »
     */
    private function bookSimultaneously(CarbonImmutable $day, array $requests): array
    {
        $startAt = microtime(true) + 2.0;
        $processes = array_map(fn (array $r) => tap(new Process(
            [PHP_BINARY, base_path('tests/Support/concurrent_pickup.php'), (string) $r[0], $day->toDateString(), $r[1]->value, (string) $startAt, '400'],
            base_path(),
            ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::getDatabaseName()],
            null,
            30,
        ))->start(), $requests);

        return array_map(function (Process $p) {
            $p->wait();
            $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());

            return trim($p->getOutput());
        }, $processes);
    }

    /** Prochain samedi encore réservable (vraie date : les processus ne partagent pas le temps figé). */
    private function nextSaturday(): CarbonImmutable
    {
        return CarbonImmutable::now('Africa/Dakar')->next('Saturday');
    }

    public function test_simultaneous_bookings_never_exceed_slot_capacity(): void
    {
        $this->seedSettings();
        app(Settings::class)->set('slot_capacity', 2);
        $saturday = $this->nextSaturday();
        $clients = collect(range(1, 4))->map(fn () => $this->activeClient(now()->toDateString()));

        $outputs = collect($this->bookSimultaneously($saturday, $clients->map(fn ($c) => [$c->id, Slot::Afternoon])->all()));

        $this->assertSame(2, $outputs->filter(fn ($o) => $o === 'OK')->count(), $outputs->implode(' | '));
        $this->assertSame(2, $outputs->filter(fn ($o) => $o === 'REFUSE: Ce créneau est complet. Choisissez-en un autre.')->count(), $outputs->implode(' | '));
        $this->assertSame(2, Cycle::where('pickup_date', $saturday->toDateString())->where('slot', Slot::Afternoon)->count());
        // La ligne pickup_slots, créée en même temps par 4 processus, existe une seule fois.
        $this->assertSame(1, DB::table('pickup_slots')->where('date', $saturday->toDateString())->where('slot', Slot::Afternoon->value)->count());
    }

    public function test_two_simultaneous_requests_of_the_same_client_create_only_one_pickup(): void
    {
        $this->seedSettings();
        $saturday = $this->nextSaturday();
        $client = $this->activeClient(now()->toDateString());

        // Double clic / deux onglets : matin et après-midi au même instant.
        $outputs = collect($this->bookSimultaneously($saturday, [[$client->id, Slot::Morning], [$client->id, Slot::Afternoon]]));

        $this->assertSame(1, $outputs->filter(fn ($o) => $o === 'OK')->count(), $outputs->implode(' | '));
        $this->assertSame(1, $outputs->filter(fn ($o) => $o === 'REFUSE: Vous avez déjà une collecte prévue.')->count(), $outputs->implode(' | '));
        $this->assertSame(1, Cycle::where('client_id', $client->id)->count());
    }
}
