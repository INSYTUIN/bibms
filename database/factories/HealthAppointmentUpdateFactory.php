<?php

namespace Database\Factories;

use App\Models\HealthAppointment;
use App\Models\HealthAppointmentUpdate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HealthAppointmentUpdate> */
class HealthAppointmentUpdateFactory extends Factory
{
    public function definition(): array
    {
        return ['health_appointment_id' => HealthAppointment::factory(), 'user_id' => null, 'status' => 'requested', 'scheduled_at' => null, 'resident_message' => null];
    }
}
