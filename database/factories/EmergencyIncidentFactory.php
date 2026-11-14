<?php

namespace Database\Factories;

use App\Models\EmergencyIncident;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EmergencyIncident> */
class EmergencyIncidentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'category' => 'other', 'priority' => 'medium', 'status' => 'open',
            'location' => fake()->streetAddress(),
            'description' => fake()->paragraph(),
            'reported_at' => now()->subHour(),
            'resolved_at' => null, 'household_id' => null, 'recorded_by' => null,
            'contact_name' => null, 'contact_phone' => null,
        ];
    }
}
