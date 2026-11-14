<?php

namespace Database\Factories;

use App\Models\HealthRecord;
use App\Models\Resident;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HealthRecord> */
class HealthRecordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'resident_id' => Resident::factory(), 'service_type' => 'consultation',
            'visited_on' => now('Asia/Manila')->toDateString(), 'provider_name' => null,
            'visit_notes' => 'Recorded visit notes.', 'follow_up_on' => null,
            'follow_up_status' => 'none', 'follow_up_completed_at' => null, 'version' => 1,
            'recorded_by' => null, 'updated_by' => null,
        ];
    }

    public function withFollowUp(string $date): static
    {
        return $this->state(fn (): array => ['follow_up_on' => $date, 'follow_up_status' => 'pending', 'visited_on' => min(now('Asia/Manila')->toDateString(), $date)]);
    }
}
