<?php

namespace Tests\Feature\Actions;

use App\Enums\Slot;
use App\Models\ClosedDay;
use App\Models\Cycle;
use App\Models\Subscription;
use App\Support\PickupSlots;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

class PickupSlotsTest extends TestCase
{
    use FottFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
    }

    /** @return list<string> « 2026-11-28 matin », … */
    private function offered(Subscription $sub): array
    {
        $out = [];
        foreach (app(PickupSlots::class)->offered($sub) as $day) {
            foreach ($day['slots'] as $slot) {
                $out[] = $day['date']->toDateString().' '.$slot->value;
            }
        }

        return $out;
    }

    public function test_weekends_of_the_next_two_weeks_are_offered(): void
    {
        $this->freezeWednesday();
        $sub = $this->activeClient('2026-11-25')->subscriptions()->first();

        $this->assertSame([
            '2026-11-28 matin', '2026-11-28 apres_midi', '2026-11-29 matin', '2026-11-29 apres_midi',
            '2026-12-05 matin', '2026-12-05 apres_midi', '2026-12-06 matin', '2026-12-06 apres_midi',
        ], $this->offered($sub));
    }

    public function test_weeks_ahead_comes_from_the_settings(): void
    {
        $this->freezeWednesday();
        app(Settings::class)->set('booking_weeks_ahead', 1);
        $sub = $this->activeClient('2026-11-25')->subscriptions()->first();

        $this->assertSame(['2026-11-28 matin', '2026-11-28 apres_midi', '2026-11-29 matin', '2026-11-29 apres_midi'], $this->offered($sub));
    }

    public function test_a_slot_starting_within_twelve_hours_is_not_offered(): void
    {
        // Vendredi 27 nov. à 21 h : samedi 8 h est dans 11 h (refusé), samedi 14 h dans 17 h (proposé).
        $this->freezeWednesday();
        $sub = $this->activeClient('2026-11-25')->subscriptions()->first();
        $this->travelTo(now()->setDate(2026, 11, 27)->setTime(21, 0));

        $offered = $this->offered($sub);
        $this->assertNotContains('2026-11-28 matin', $offered);
        $this->assertContains('2026-11-28 apres_midi', $offered);
        $this->assertSame('Ce créneau commence trop tôt. Choisissez un autre créneau.',
            app(PickupSlots::class)->unavailableReason($sub, now()->setDate(2026, 11, 28), Slot::Morning));
    }

    public function test_no_slot_after_the_paid_until_date(): void
    {
        $this->freezeWednesday();
        // Commencé le 3 nov. : payé jusqu'au 2 déc. → rien le 5-6 déc.
        $sub = $this->activeClient('2026-11-03')->subscriptions()->first();

        $this->assertSame(['2026-11-28 matin', '2026-11-28 apres_midi', '2026-11-29 matin', '2026-11-29 apres_midi'], $this->offered($sub));
    }

    public function test_closed_days_are_not_offered(): void
    {
        $this->freezeWednesday();
        ClosedDay::create(['date' => '2026-11-29', 'reason' => 'Fête']);
        $sub = $this->activeClient('2026-11-25')->subscriptions()->first();

        $offered = $this->offered($sub);
        $this->assertNotContains('2026-11-29 matin', $offered);
        $this->assertNotContains('2026-11-29 apres_midi', $offered);
        $this->assertContains('2026-11-28 matin', $offered);
    }

    public function test_full_slots_are_not_offered(): void
    {
        $this->freezeWednesday();
        app(Settings::class)->set('slot_capacity', 1);
        $other = $this->activeClient('2026-11-25');
        Cycle::create(['client_id' => $other->id, 'subscription_id' => $other->subscriptions()->first()->id, 'pickup_date' => '2026-11-28', 'slot' => Slot::Morning]);
        $sub = $this->activeClient('2026-11-25')->subscriptions()->first();

        $this->assertNotContains('2026-11-28 matin', $this->offered($sub));
        $this->assertContains('2026-11-28 apres_midi', $this->offered($sub));
    }

    public function test_slots_of_a_period_without_passages_left_are_not_offered(): void
    {
        $this->freezeWednesday();
        // Commencé le 3 nov. (période 3 nov. – 2 déc.), Essential = 2 passages, déjà 2 utilisés.
        $client = $this->activeClient('2026-11-03');
        $sub = $client->subscriptions()->first();
        foreach (['2026-11-07', '2026-11-14'] as $d) {
            Cycle::create(['client_id' => $client->id, 'subscription_id' => $sub->id, 'pickup_date' => $d, 'slot' => Slot::Morning, 'step' => 'livre']);
        }

        $this->assertSame([], $this->offered($sub));
    }
}
