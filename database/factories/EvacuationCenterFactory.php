<?php

namespace Database\Factories;

use App\Models\EvacuationCenter;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EvacuationCenter> */
class EvacuationCenterFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'address' => 'Test address',
            'latitude' => 6.736,
            'longitude' => 125.356,
            'capacity' => 100,
            'is_open' => true,
        ];
    }
}
