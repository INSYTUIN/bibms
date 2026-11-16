<?php

namespace Database\Seeders;

use App\Models\RecordDeletion;
use Illuminate\Database\Seeder;

class RecordDeletionSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment(['local', 'testing'])) {
            RecordDeletion::factory()->create();
        }
    }
}
