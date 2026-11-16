<?php

namespace Database\Factories;

use App\Models\DataImport;
use App\Models\DataImportItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<DataImportItem> */
class DataImportItemFactory extends Factory
{
    public function definition(): array
    {
        return ['data_import_id' => DataImport::factory(), 'type' => 'households', 'fingerprint' => hash('sha256', (string) Str::uuid()), 'record_id' => 1];
    }
}
