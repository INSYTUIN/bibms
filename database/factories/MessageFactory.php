<?php

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Message> */
class MessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'sender_id' => fn (array $attributes): int => Conversation::query()->findOrFail($attributes['conversation_id'])->user_one_id,
            'kind' => 'text', 'body' => fake()->paragraph(), 'client_token' => (string) Str::uuid(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Message $message): void {
            $conversation = $message->conversation;
            $conversation->forceFill(['last_message_id' => $message->id, 'last_message_at' => $message->created_at])->save();
        });
    }
}
