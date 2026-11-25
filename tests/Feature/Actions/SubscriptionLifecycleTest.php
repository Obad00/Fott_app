<?php

namespace Tests\Feature\Actions;

use App\Actions\ExpireSubscriptions;
use App\Actions\RecordPayment;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Periodicity;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Staff;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

class SubscriptionLifecycleTest extends TestCase
{
    use FottFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
    }

    public function test_recorded_payment_starts_the_subscription(): void
    {
        $staff = Staff::factory()->create();
        $sub = $this->unpaidClient(periodicity: Periodicity::Annual)->subscriptions()->first();

        $payment = app(RecordPayment::class)->handle($staff, $sub, 153600, PaymentMethod::Cash);

        $this->assertSame(PaymentStatus::Received, $payment->status);
        $this->assertSame($staff->id, $payment->verified_by);
        $this->assertMatchesRegularExpression('/^PA-\d{6}$/', $payment->reference);
        $sub->refresh();
        $this->assertSame(SubscriptionStatus::Active, $sub->status);
        $this->assertSame(['2026-11-25', '2027-11-24'], [$sub->starts_on->toDateString(), $sub->ends_on->toDateString()]);
        $this->assertEqualsCanonicalizing(['Paiement reçu', 'Abonnement activé'], AuditLog::pluck('action')->all());
    }

    public function test_payment_must_match_the_frozen_price(): void
    {
        $sub = $this->unpaidClient()->subscriptions()->first();

        $this->expectException(ValidationException::class);
        app(RecordPayment::class)->handle(Staff::factory()->create(), $sub, 15000, PaymentMethod::Wave);
    }

    public function test_subscriptions_past_their_paid_until_date_expire(): void
    {
        $old = $this->activeClient('2026-10-20')->subscriptions()->first();   // payé jusqu'au 19 nov.
        $current = $this->activeClient('2026-11-10')->subscriptions()->first(); // payé jusqu'au 9 déc.

        $this->assertSame(1, app(ExpireSubscriptions::class)->handle());

        $this->assertSame(SubscriptionStatus::Expired, $old->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $current->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'Abonnement expiré')->whereNull('actor_id')->exists());
    }

    public function test_expiry_is_scheduled_every_night(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'subscriptions:expire');

        $this->assertNotNull($event);
        $this->assertSame('5 0 * * *', $event->expression);
    }
}
