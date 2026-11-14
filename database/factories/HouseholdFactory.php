<?php

namespace Database\Factories;

use App\Models\Household;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Household>
 */
class HouseholdFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'household_no' => fake()->unique()->numerify('HH-######'),
            'purok' => 'Purok '.fake()->numberBetween(1, 5),
            'address' => fake()->streetAddress(),
            'contact_phone' => null,
        ];
    }
}
