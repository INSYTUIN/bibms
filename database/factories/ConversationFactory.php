<?php

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Conversation> */
class ConversationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_one_id' => User::factory()->state(['role' => 'health']),
            'user_two_id' => User::factory()->state(['role' => 'emergency']),
            'subject' => fake()->sentence(3), 'status' => 'approved', 'version' => 1,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Conversation $conversation): void {
            $ids = [$conversation->user_one_id, $conversation->user_two_id];
            sort($ids);
            $conversation->user_one_id = $ids[0];
            $conversation->user_two_id = $ids[1];
        });
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'user_one_id' => User::factory()->resident(),
            'resident_user_id' => fn (array $attributes): int => $attributes['user_one_id'],
            'status' => 'pending', 'request_reason' => 'I need help with a barangay service.', 'requested_at' => now(),
        ]);
    }
}
