<?php

namespace Tests\Feature\Actions;

use App\Actions\CancelPickup;
use App\Actions\RequestPickup;
use App\Enums\ActorType;
use App\Enums\CycleStep;
use App\Enums\Slot;
use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

class CancelPickupTest extends TestCase
{
    use FottFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
    }

    public function test_cancelling_gives_the_passage_back_and_writes_the_journal(): void
    {
        $client = $this->activeClient('2026-11-25');
        $sub = $client->subscriptions()->first();
        $cycle = app(RequestPickup::class)->handle($client, CarbonImmutable::parse('2026-11-28'), Slot::Morning);
        $this->assertSame(1, $sub->usageIn($sub->periodAt())['cycles']);

        app(CancelPickup::class)->handle($client, $cycle);

        $cycle->refresh();
        $this->assertSame(CycleStep::Cancelled, $cycle->step);
        $this->assertNotNull($cycle->cancelled_at);
        $this->assertSame(0, $sub->usageIn($sub->periodAt())['cycles'], 'le passage est rendu');
        $log = AuditLog::where('action', 'Collecte annulée')->sole();
        $this->assertSame(ActorType::Client, $log->actor_type);
        $this->assertSame($client->id, $log->actor_id);
        // Le client peut redemander une collecte.
        $this->assertSame(CycleStep::Planned, app(RequestPickup::class)->handle($client, CarbonImmutable::parse('2026-11-29'), Slot::Morning)->step);
    }

    public function test_only_planned_pickups_can_be_cancelled(): void
    {
        $client = $this->activeClient('2026-11-25');
        $cycle = app(RequestPickup::class)->handle($client, CarbonImmutable::parse('2026-11-28'), Slot::Morning);
        $cycle->update(['step' => CycleStep::PickedUp]);

        $this->expectException(ValidationException::class);
        app(CancelPickup::class)->handle($client, $cycle);
    }

    public function test_cannot_cancel_once_the_slot_has_started(): void
    {
        $client = $this->activeClient('2026-11-25');
        $cycle = app(RequestPickup::class)->handle($client, CarbonImmutable::parse('2026-11-28'), Slot::Morning);
        $this->travelTo(CarbonImmutable::parse('2026-11-28 08:30', 'Africa/Dakar'));

        try {
            app(CancelPickup::class)->handle($client, $cycle);
            $this->fail('Annulation refusée attendue.');
        } catch (ValidationException $e) {
            $this->assertSame('Le créneau a commencé : appelez FOTT pour annuler.', $e->errors()['cancel'][0]);
        }
        $this->assertSame(CycleStep::Planned, $cycle->fresh()->step);
    }

    public function test_a_client_cannot_cancel_someone_else_pickup(): void
    {
        $owner = $this->activeClient('2026-11-25');
        $cycle = app(RequestPickup::class)->handle($owner, CarbonImmutable::parse('2026-11-28'), Slot::Morning);

        $this->expectException(AuthorizationException::class);
        app(CancelPickup::class)->handle($this->activeClient('2026-11-25'), $cycle);
    }
}
