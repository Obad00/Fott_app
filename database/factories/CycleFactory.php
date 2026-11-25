<?php

namespace Database\Factories;

use App\Enums\CycleStep;
use App\Enums\Slot;
use App\Models\Cycle;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Cycle> */
class CycleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory()->active(),
            'client_id' => fn (array $attr) => Subscription::find($attr['subscription_id'])->client_id,
            'pickup_date' => now()->next('Saturday'),
            'slot' => Slot::Morning,
            'step' => CycleStep::Planned,
        ];
    }
}
