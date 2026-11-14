<?php

namespace Database\Factories;

use App\Models\ResidentAccessRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ResidentAccessRequest> */
class ResidentAccessRequestFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory()->state(['role' => 'pending']), 'birth_date' => '1990-01-01', 'address' => 'Barangay Balutakay', 'contact_phone' => '09171234567', 'status' => 'pending'];
    }
}
