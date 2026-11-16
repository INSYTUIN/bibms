<?php

namespace Database\Seeders;

use App\Models\MessageBroadcastRecipient;
use Illuminate\Database\Seeder;

class MessageBroadcastRecipientSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment(['local', 'testing'])) {
            MessageBroadcastRecipient::factory()->count(3)->create();
        }
    }
}
