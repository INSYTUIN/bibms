<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class BarangayNotification extends Notification
{
    public function __construct(
        public string $kind,
        public int|string $sourceId,
        public string $eventKey,
        public ?int $sourceVersion = null,
        public ?string $detail = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return [BarangayDatabaseChannel::class];
    }

    /** @return array{title: string, message: string} */
    public function data(): array
    {
        [$title, $message] = match ($this->kind) {
            'announcement' => ['New announcement', 'A barangay announcement is ready to read.'],
            'emergency_reply' => ['Emergency report reply', 'The emergency team sent an update to your report.'],
            'health_reply' => ['Health center reply', 'The health center sent an update to your appointment.'],
            'message' => ['New message', 'You received a private message.'],
            'message_request' => ['Resident message request', 'A resident is requesting permission to message you.'],
            'broadcast' => ['Barangay broadcast', 'An administrator sent you a broadcast message.'],
            'activity' => ['Activity coming soon', 'A community activity is coming up.'],
            default => ['Barangay update', 'You have a new update.'],
        };

        return ['title' => $title, 'message' => $this->detail ?? $message];
    }

    /** @return array{title: string, message: string} */
    public function toDatabase(object $notifiable): array
    {
        return $this->data();
    }
}
