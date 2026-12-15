<?php

namespace Database\Factories;

use App\Models\EvacuationCenter;
use App\Models\EvacuationStay;
use App\Models\Resident;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EvacuationStay> */
class EvacuationStayFactory extends Factory
{
    public function definition(): array
    {
        return [
            'evacuation_center_id' => EvacuationCenter::factory(),
            'resident_id' => Resident::factory(),
            'active_resident_id' => fn (array $attributes): ?int => isset($attributes['checked_out_at']) ? null : $attributes['resident_id'],
            'checked_in_at' => now(),
        ];
    }
}
