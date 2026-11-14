<?php

namespace Database\Factories;

use App\Models\HealthRecord;
use App\Models\HealthRecordUpdate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HealthRecordUpdate> */
class HealthRecordUpdateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'health_record_id' => HealthRecord::factory(), 'user_id' => null,
            'event_type' => 'created', 'notes' => null,
            'snapshot' => [
                'service_type' => 'consultation', 'visited_on' => '2020-01-01',
                'provider_name' => null, 'visit_notes' => 'Recorded visit notes.',
                'follow_up_on' => null, 'follow_up_status' => 'none',
            ],
        ];
    }
}
