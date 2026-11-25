<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Quartier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Client> */
class ClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '22177'.fake()->unique()->numerify('#######'),
            'quartier_id' => Quartier::factory(),
            'address' => 'Villa '.fake()->numberBetween(1, 99).', près de la pharmacie',
        ];
    }
}
