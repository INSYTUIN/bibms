<?php

namespace Database\Factories;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Announcement> */
class AnnouncementFactory extends Factory
{
    public function definition(): array
    {
        return ['author_id' => User::factory()->state(['role' => 'admin']), 'department' => 'general', 'audience' => 'both', 'title' => fake()->sentence(4), 'body' => fake()->paragraph(), 'published_at' => now(), 'version' => 1];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['published_at' => null]);
    }
}
