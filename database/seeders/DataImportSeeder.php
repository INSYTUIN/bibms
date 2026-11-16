<?php

namespace Database\Seeders;

use App\Models\DataImport;
use Illuminate\Database\Seeder;

class DataImportSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment(['local', 'testing'])) {
            DataImport::factory()->create(['status' => 'expired', 'expires_at' => now()->subMinute()]);
        }
    }
}
