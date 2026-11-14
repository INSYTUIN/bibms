<?php

namespace Database\Factories;

use App\Models\BarangayProject;
use App\Models\Budget;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BarangayProject> */
class BarangayProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'budget_id' => Budget::factory(), 'title' => fake()->sentence(4),
            'location' => 'Barangay Balutakay', 'description' => 'Community project details.',
            'status' => 'planned', 'progress' => 0, 'published_at' => null, 'version' => 1,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => ['published_at' => now()]);
    }
}
