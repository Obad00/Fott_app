<?php

namespace Tests\Feature\Actions;

use App\Actions\RequestPickup;
use App\Enums\ActorType;
use App\Enums\CycleStep;
use App\Enums\Periodicity;
use App\Enums\Slot;
use App\Models\AuditLog;
use App\Models\ClosedDay;
use App\Models\Cycle;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

class RequestPickupTest extends TestCase
{
    use FottFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
    }

    private function book($client, string $date = '2026-11-28', Slot $slot = Slot::Morning): Cycle
    {
        return app(RequestPickup::class)->handle($client, CarbonImmutable::parse($date), $slot);
    }

    private function assertRefused(callable $fn, string $message): void
    {
        try {
            $fn();
            $this->fail('Une ValidationException était attendue.');
        } catch (ValidationException $e) {
            $this->assertSame($message, $e->errors()['when'][0]);
        }
    }

    public function test_creates_a_planned_cycle_and_writes_the_journal(): void
    {
        $client = $this->activeClient('2026-11-25');

        $cycle = $this->book($client, '2026-11-29', Slot::Afternoon);

        $this->assertSame(CycleStep::Planned, $cycle->step);
        $this->assertSame('2026-11-29', $cycle->pickup_date->toDateString());
        $this->assertMatchesRegularExpression('/^CY-\d{6}$/', $cycle->reference);
        $log = AuditLog::where('action', 'Collecte demandée')->sole();
        $this->assertSame(ActorType::Client, $log->actor_type);
        $this->assertTrue($log->subject->is($cycle));
    }

    public function test_refused_when_the_subscription_is_not_active(): void
    {
        $client = $this->unpaidClient();

        $this->assertRefused(fn () => $this->book($client), 'Votre abonnement n’est pas actif.');
    }

    public function test_only_one_planned_pickup_at_a_time(): void
    {
        $client = $this->activeClient('2026-11-25');
        $this->book($client);

        $this->assertRefused(fn () => $this->book($client, '2026-12-05'), 'Vous avez déjà une collecte prévue.');
    }

    public function test_capacity_of_the_slot_is_respected(): void
    {
        app(Settings::class)->set('slot_capacity', 2);
        $this->book($this->activeClient('2026-11-25'));
        $this->book($this->activeClient('2026-11-25'));

        $this->assertRefused(fn () => $this->book($this->activeClient('2026-11-25')), 'Ce créneau est complet. Choisissez-en un autre.');
        $this->assertSame(2, Cycle::count());
    }

    public function test_cancelled_pickups_free_the_slot(): void
    {
        app(Settings::class)->set('slot_capacity', 1);
        $first = $this->book($this->activeClient('2026-11-25'));
        $first->update(['step' => CycleStep::Cancelled]);

        $this->assertInstanceOf(Cycle::class, $this->book($this->activeClient('2026-11-25')));
    }

    public function test_passages_quota_is_counted_on_the_period_of_the_chosen_day(): void
    {
        // Commencé le 3 nov. : période 1 = 3 nov.–2 déc. Les 2 passages sont utilisés.
        $client = $this->activeClient('2026-11-03', periodicity: Periodicity::Annual);
        $sub = $client->subscriptions()->first();
        foreach (['2026-11-07', '2026-11-14'] as $d) {
            Cycle::create(['client_id' => $client->id, 'subscription_id' => $sub->id, 'pickup_date' => $d, 'slot' => Slot::Morning, 'step' => CycleStep::Delivered]);
        }

        $this->assertRefused(fn () => $this->book($client, '2026-11-28'), 'Vous avez déjà utilisé tous vos passages pour cette période.');
        // Le 5 déc. tombe dans la période suivante (3 déc.–2 janv.) : c'est possible.
        $this->assertSame('2026-12-05', $this->book($client, '2026-12-05')->pickup_date->toDateString());
    }

    public function test_rules_of_offered_slots_are_enforced_on_submission(): void
    {
        $client = $this->activeClient('2026-11-25');

        $this->assertRefused(fn () => $this->book($client, '2026-11-27'), 'Les collectes ont lieu le samedi ou le dimanche.');
        $this->assertRefused(fn () => $this->book($client, '2026-12-12'), 'Ce créneau est trop loin. Choisissez une date dans les prochaines semaines.');
        ClosedDay::create(['date' => '2026-11-28']);
        $this->assertRefused(fn () => $this->book($client, '2026-11-28'), 'FOTT ne passe pas ce jour-là. Choisissez un autre jour.');
    }
}
