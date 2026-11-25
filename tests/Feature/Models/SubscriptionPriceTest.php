<?php

namespace Tests\Feature\Models;

use App\Enums\Periodicity;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionPriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_price_and_quota_are_frozen_on_the_subscription(): void
    {
        $plan = Plan::factory()->create(['quota_kg' => 60, 'cycles_included' => 4, 'monthly_price' => 48000, 'annual_price' => 460800]);

        $sub = Subscription::freezeFrom($plan, Periodicity::Annual);
        $sub->client_id = Client::factory()->create()->id;
        $sub->save();

        $plan->update(['monthly_price' => 55000, 'annual_price' => 528000, 'quota_kg' => 50, 'cycles_included' => 3]);
        $sub->refresh();

        $this->assertSame(460800, $sub->price);
        $this->assertSame(60, $sub->quota_kg);
        $this->assertSame(4, $sub->cycles_included);
        $this->assertSame(SubscriptionStatus::Unpaid, $sub->status);
    }

    public function test_suggested_annual_price_is_twelve_months_minus_discount(): void
    {
        $this->assertSame(153600, Plan::suggestedAnnualPrice(16000, 20));
        $this->assertSame(460800, Plan::suggestedAnnualPrice(48000, 20));
        $this->assertSame(883200, Plan::suggestedAnnualPrice(92000, 20));
    }
}
