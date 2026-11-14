<?php

namespace Database\Factories;

use App\Models\HealthAppointment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HealthAppointment> */
class HealthAppointmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->resident(),
            'resident_id' => fn (array $attributes): int => User::findOrFail($attributes['user_id'])->resident_id,
            'service_type' => 'consultation', 'preferred_date' => now('Asia/Manila')->addDay()->toDateString(),
            'preferred_period' => 'morning', 'appointment_reason' => 'Appointment request details.',
            'contact_phone' => '09171234567', 'status' => 'requested', 'version' => 1,
        ];
    }
}
