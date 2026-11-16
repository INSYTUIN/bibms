<?php

namespace Database\Seeders;

use App\Models\MessageBroadcast;
use App\Models\MessageBroadcastRecipient;
use Illuminate\Database\Seeder;

class MessageBroadcastSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment(['local', 'testing'])) {
            MessageBroadcast::factory()->has(MessageBroadcastRecipient::factory()->count(3), 'recipients')->create();
        }
    }
}
