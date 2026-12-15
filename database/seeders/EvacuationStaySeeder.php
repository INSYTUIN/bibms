<?php

namespace Database\Seeders;

use App\Models\EvacuationStay;
use Illuminate\Database\Seeder;

class EvacuationStaySeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('testing')) {
            EvacuationStay::factory()->count(3)->create();
        }
    }
}
