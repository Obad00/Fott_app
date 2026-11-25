<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Plan> */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        $monthly = fake()->randomElement([16000, 48000, 92000]);

        return [
            'name' => 'FOTT '.fake()->unique()->word(),
            'quota_kg' => 20,
            'cycles_included' => 2,
            'monthly_price' => $monthly,
            'annual_price' => Plan::suggestedAnnualPrice($monthly, 20),
            'on_sale' => true,
            'sort_order' => 0,
        ];
    }
}
