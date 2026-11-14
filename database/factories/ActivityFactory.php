<?php

namespace Database\Factories;

use App\Models\Activity;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Activity> */
class ActivityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4), 'category' => 'community',
            'starts_at' => now('Asia/Manila')->addDay()->setTime(9, 0)->utc(),
            'location' => 'Barangay hall', 'description' => null,
            'created_by' => null, 'deleted_by' => null,
        ];
    }
}
