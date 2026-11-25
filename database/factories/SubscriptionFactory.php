<?php

namespace Database\Factories;

use App\Enums\Periodicity;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subscription> */
class SubscriptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'plan_id' => Plan::factory(),
            'periodicity' => Periodicity::Monthly,
            'price' => 16000,
            'quota_kg' => 20,
            'cycles_included' => 2,
            'status' => SubscriptionStatus::Unpaid,
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => [
            'status' => SubscriptionStatus::Active,
            'starts_on' => now()->startOfDay(),
            'ends_on' => now()->addMonth()->subDay()->startOfDay(),
        ]);
    }
}
