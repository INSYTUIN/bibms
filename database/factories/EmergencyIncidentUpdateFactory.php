<?php

namespace Database\Factories;

use App\Models\EmergencyIncident;
use App\Models\EmergencyIncidentUpdate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EmergencyIncidentUpdate> */
class EmergencyIncidentUpdateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'emergency_incident_id' => EmergencyIncident::factory(),
            'user_id' => null, 'event_type' => 'response', 'previous_status' => 'open',
            'status' => 'open', 'notes' => fake()->sentence(),
        ];
    }
}
