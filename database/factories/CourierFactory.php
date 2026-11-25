<?php

namespace Database\Factories;

use App\Enums\CourierStatus;
use App\Enums\Transport;
use App\Models\Courier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Courier> */
class CourierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '22176'.fake()->unique()->numerify('#######'),
            'transport' => Transport::Moto,
            'status' => CourierStatus::Active,
        ];
    }
}
