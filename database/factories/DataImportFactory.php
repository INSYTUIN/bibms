<?php

namespace Database\Factories;

use App\Models\DataImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<DataImport> */
class DataImportFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory()->state(['role' => 'admin']), 'type' => 'households', 'filename' => 'households.csv', 'fingerprint' => hash('sha256', (string) Str::uuid()), 'status' => 'ready', 'row_count' => 1, 'payload' => [], 'errors' => [], 'expires_at' => now()->addMinutes(30)];
    }
}
