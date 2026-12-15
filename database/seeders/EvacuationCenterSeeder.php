<?php

namespace Database\Seeders;

use App\Models\EvacuationCenter;
use Illuminate\Database\Seeder;

class EvacuationCenterSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('testing')) {
            EvacuationCenter::factory()->count(2)->create();
        }
    }
}
