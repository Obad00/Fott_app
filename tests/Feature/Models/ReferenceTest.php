<?php

namespace Tests\Feature\Models;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Cycle;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_readable_references_are_generated_on_creation(): void
    {
        $cycle = Cycle::factory()->create();
        $payment = Payment::create([
            'client_id' => $cycle->client_id,
            'subscription_id' => $cycle->subscription_id,
            'type' => PaymentType::Subscription,
            'amount' => 16000,
            'status' => PaymentStatus::Received,
        ]);

        $this->assertMatchesRegularExpression('/^AB-\d{6}$/', $cycle->subscription->reference);
        $this->assertMatchesRegularExpression('/^PA-\d{6}$/', $payment->reference);
        $this->assertMatchesRegularExpression('/^CY-\d{6}$/', $cycle->reference);
    }

    public function test_references_are_unique(): void
    {
        $refs = Subscription::factory()->count(30)->create()->pluck('reference');

        $this->assertCount(30, $refs->unique());
    }

    public function test_an_explicit_reference_is_kept(): void
    {
        $sub = Subscription::factory()->create(['reference' => 'AB-000042']);

        $this->assertSame('AB-000042', $sub->reference);
    }
}
