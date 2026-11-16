<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

class BarangayDatabaseChannel
{
    public function send(User $notifiable, BarangayNotification $notification): DatabaseNotification
    {
        return $notifiable->notifications()->firstOrCreate(['event_key' => $notification->eventKey], [
            'id' => $notification->id ?? (string) Str::uuid(), 'type' => BarangayNotification::class,
            'kind' => $notification->kind, 'source_id' => (string) $notification->sourceId,
            'source_version' => $notification->sourceVersion, 'data' => $notification->data(), 'read_at' => null,
        ]);
    }
}
