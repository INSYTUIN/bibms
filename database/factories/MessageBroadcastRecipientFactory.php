<?php

namespace Database\Factories;

use App\Models\MessageBroadcast;
use App\Models\MessageBroadcastRecipient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MessageBroadcastRecipient> */
class MessageBroadcastRecipientFactory extends Factory
{
    public function definition(): array
    {
        return ['message_broadcast_id' => MessageBroadcast::factory(), 'user_id' => User::factory()->resident()];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (MessageBroadcastRecipient $recipient): void {
            $recipient->broadcast()->increment('recipient_count');
        });
    }
}
