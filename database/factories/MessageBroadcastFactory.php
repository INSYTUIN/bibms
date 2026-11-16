<?php

namespace Database\Factories;

use App\Models\MessageBroadcast;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<MessageBroadcast> */
class MessageBroadcastFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sender_id' => User::factory()->state(['role' => 'admin']),
            'subject' => fake()->sentence(3), 'body' => fake()->paragraph(), 'audience' => 'everyone',
            'client_token' => (string) Str::uuid(), 'recipient_count' => 0,
        ];
    }
}
