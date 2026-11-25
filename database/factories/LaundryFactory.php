<?php

namespace Database\Factories;

use App\Models\Laundry;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Laundry> */
class LaundryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Blanchisserie '.fake()->unique()->lastName(),
            'phone' => '2217'.fake()->randomElement(['0', '6', '7', '8']).fake()->numerify('#######'),
            'address' => fake()->streetAddress().', Dakar',
            'active' => true,
        ];
    }
}
