<?php

namespace Database\Seeders;

use App\Models\HealthRecord;
use Illuminate\Database\Seeder;

class HealthRecordSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        HealthRecord::factory()->count(5)->create();
    }
}
