<?php

namespace Database\Factories;

use App\Models\Household;
use App\Models\Resident;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Resident> */
class ResidentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'household_id' => Household::factory(),
            'first_name' => fake()->firstName(),
            'middle_name' => null,
            'last_name' => fake()->lastName(),
            'suffix' => null,
            'birth_date' => null,
            'sex' => null,
            'civil_status' => null,
            'contact_phone' => null,
        ];
    }
}
