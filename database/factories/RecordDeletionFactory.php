<?php

namespace Database\Factories;

use App\Models\RecordDeletion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecordDeletion> */
class RecordDeletionFactory extends Factory
{
    public function definition(): array
    {
        return ['actor_id' => User::factory()->state(['role' => 'admin']), 'type' => 'households', 'record_ids' => [1], 'record_count' => 1];
    }
}
