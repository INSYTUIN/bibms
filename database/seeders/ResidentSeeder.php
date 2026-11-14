<?php

namespace Database\Seeders;

use App\Models\Household;
use App\Models\Resident;
use Illuminate\Database\Seeder;

class ResidentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        Resident::factory()->count(5)->for(Household::factory())->create();
    }
}
