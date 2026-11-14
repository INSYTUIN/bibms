<?php

namespace Database\Factories;

use App\Models\Budget;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Budget> */
class BudgetFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->unique()->sentence(3), 'fiscal_year' => now('Asia/Manila')->year, 'allocated_cents' => 1000000, 'notes' => null, 'version' => 1, 'recorded_by' => null, 'updated_by' => null];
    }
}
