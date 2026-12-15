<?php

namespace Database\Factories;

use App\Models\Household;
use App\Models\Purok;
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
            'household_no' => sprintf('HH-%04d', fake()->unique()->numberBetween(5000, 9999)),
            'purok_id' => Purok::factory(),
            'survey_date' => fake()->dateTimeBetween('-1 year', 'now', 'Asia/Manila')->format('Y-m-d'),
            'contact_phone' => null,
        ];
    }
}
