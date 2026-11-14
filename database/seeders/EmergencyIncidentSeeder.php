<?php

namespace Database\Seeders;

use App\Models\EmergencyIncident;
use Illuminate\Database\Seeder;

class EmergencyIncidentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        EmergencyIncident::factory()->count(5)->create();
    }
}
