<?php

namespace App\Console\Commands;

use App\UserNotifications;
use Illuminate\Console\Command;

class SendDueNotifications extends Command
{
    protected $signature = 'notifications:send-due';

    protected $description = 'Deliver due announcements and upcoming activity reminders';

    public function handle(UserNotifications $notifications): int
    {
        $notifications->sendDue();
        $this->info('Due announcements and activity reminders processed.');

        return self::SUCCESS;
    }
}
