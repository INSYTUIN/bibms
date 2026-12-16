<?php

namespace App;

use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Conversation;
use App\Models\EmergencyIncidentUpdate;
use App\Models\HealthAppointmentUpdate;
use App\Models\Message;
use App\Models\MessageBroadcast;
use App\Models\User;
use App\Notifications\BarangayNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserNotifications
{
    public function __construct(public Messaging $messaging) {}

    public function announcement(Announcement $announcement): void
    {
        DB::transaction(function () use ($announcement): void {
            $record = Announcement::query()->lockForUpdate()->find($announcement->id);
            if (! $record || ! $record->published_at || $record->published_at->isFuture()
                || $record->notification_version === $record->version) {
                return;
            }
            $this->deliver($this->announcementRecipients($record), 'announcement', $record->id,
                'announcement:'.$record->id.':'.$record->version, $record->version, $record->title);
            $record->forceFill(['notification_version' => $record->version])->saveQuietly();
        }, 3);
    }

    public function conversation(Conversation $conversation): void
    {
        if ($conversation->requested_at === null
            || (! $conversation->wasRecentlyCreated && ! $conversation->wasChanged(['status', 'requested_at']))) {
            return;
        }
        if ($conversation->status !== 'pending') {
            $this->base()->where('kind', 'message_request')->where('source_id', $conversation->id)
                ->whereNull('read_at')->update(['read_at' => now()]);

            return;
        }
        $recipientId = $conversation->user_one_id === $conversation->resident_user_id
            ? $conversation->user_two_id : $conversation->user_one_id;
        $recipients = $this->messaging->activeUsers()->whereIn('role', Messaging::STAFF_ROLES)
            ->where(fn (Builder $query): Builder => $query->whereKey($recipientId)->orWhere('role', 'admin'));
        $this->deliver($recipients, 'message_request', $conversation->id,
            'request:'.$conversation->id.':'.$conversation->version, $conversation->version);
    }

    public function message(Message $message): void
    {
        $conversation = $message->conversation;
        if (! $conversation) {
            return;
        }
        $excluded = $message->sender_id ?? $conversation->reviewed_by;
        $recipients = $this->messaging->activeUsers()->whereKey([$conversation->user_one_id, $conversation->user_two_id])
            ->when($excluded, fn (Builder $query): Builder => $query->whereKeyNot($excluded));
        $this->deliver($recipients, 'message', $message->id, 'message:'.$message->id);
    }

    public function emergencyReply(EmergencyIncidentUpdate $update): void
    {
        if (trim($update->resident_message ?? '') === '' || ! $update->incident?->reporter_user_id) {
            return;
        }
        $recipients = $this->residents()->whereKey($update->incident->reporter_user_id)->whereKeyNot($update->user_id);
        $this->deliver($recipients, 'emergency_reply', $update->id, 'emergency:'.$update->id);
    }

    public function healthReply(HealthAppointmentUpdate $update): void
    {
        $appointment = $update->appointment;
        if (! $appointment || trim($update->resident_message ?? '') === '' || $update->user_id === $appointment->user_id) {
            return;
        }
        $recipients = $this->residents()->whereKey($appointment->user_id)->where('resident_id', $appointment->resident_id);
        $this->deliver($recipients, 'health_reply', $update->id, 'health:'.$update->id);
    }

    public function broadcast(MessageBroadcast $broadcast): void
    {
        if ($broadcast->recipient_count < 1 || ! $broadcast->wasChanged('recipient_count')) {
            return;
        }
        $recipients = $this->messaging->activeUsers()->whereIn('id', $broadcast->recipients()->select('user_id'));
        $this->deliver($recipients, 'broadcast', $broadcast->id, 'broadcast:'.$broadcast->id);
    }

    public function activityReminders(?User $only = null): int
    {
        if ($only && ($only->role !== 'resident' || $only->resident_id === null)) {
            return 0;
        }
        $sent = 0;
        Activity::query()->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDay())
            ->chunkById(100, function (Collection $activities) use ($only, &$sent): void {
                foreach ($activities as $activity) {
                    $stage = $activity->starts_at->lte(now()->addHour()) ? 'hour' : 'day';
                    $recipients = $this->residents()->when($only, fn (Builder $query): Builder => $query->whereKey($only->id));
                    $detail = $activity->title.' starts '.$activity->starts_at->timezone('Asia/Manila')->format('M j, Y \a\t g:i A').'.';
                    $sent += $this->deliver($recipients, 'activity', $activity->id,
                        'activity:'.$activity->id.':'.$activity->starts_at->timestamp.':'.$stage, null, $detail);
                }
            });

        return $sent;
    }

    public function sendDue(): void
    {
        $this->pendingAnnouncements()->chunkById(50, function (Collection $announcements): void {
            foreach ($announcements as $announcement) {
                $this->announcement($announcement);
            }
        });
        $this->activityReminders();
    }

    public function syncPublicFor(User $user): void
    {
        $key = 'notification-sync:'.$user->id;
        if (Cache::has($key)) {
            return;
        }
        Cache::lock($key.':lock', 20)->get(function () use ($user, $key): void {
            if ($user->role !== 'admin') {
                $this->pendingAnnouncements()->visibleTo($user)->where('author_id', '<>', $user->id)
                    ->whereNotExists(function (QueryBuilder $query) use ($user): void {
                        $query->selectRaw('1')->from('notifications')
                            ->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)
                            ->where('kind', 'announcement')->whereColumn('source_id', 'announcements.id')
                            ->whereColumn('source_version', 'announcements.version');
                    })->limit(25)->get()->each(function (Announcement $announcement) use ($user): void {
                        $this->deliver($this->announcementRecipients($announcement)->whereKey($user->id), 'announcement', $announcement->id,
                            'announcement:'.$announcement->id.':'.$announcement->version, $announcement->version, $announcement->title);
                    });
            }
            $this->activityReminders($user);
            Cache::put($key, true, 60);
        });
    }

    public function visible(User $user): Builder
    {
        $query = $this->base()->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id);
        if (! $this->messaging->active($user)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where(fn (Builder $query): Builder => $query->where('kind', 'message')->whereIn('source_id',
                Message::query()->select('id')->whereHas('conversation', fn (Builder $query): Builder => $query->forUser($user))))
                ->orWhere(fn (Builder $query): Builder => $query->where('kind', 'broadcast')->whereIn('source_id',
                    MessageBroadcast::query()->select('id')->whereHas('recipients', fn (Builder $query): Builder => $query->where('user_id', $user->id))));
            if ($user->role !== 'admin') {
                $query->orWhere(fn (Builder $query): Builder => $query->where('kind', 'announcement')->whereIn('source_id',
                    Announcement::query()->published()->visibleTo($user)->select('id')));
            }
            if ($user->role === 'resident') {
                $query->orWhere(fn (Builder $query): Builder => $query->where('kind', 'emergency_reply')->whereIn('source_id',
                    EmergencyIncidentUpdate::query()->select('id')->whereNotNull('resident_message')->where('resident_message', '<>', '')
                        ->whereHas('incident', fn (Builder $query): Builder => $query->where('reporter_user_id', $user->id))))
                    ->orWhere(fn (Builder $query): Builder => $query->where('kind', 'health_reply')->whereIn('source_id',
                        HealthAppointmentUpdate::query()->select('id')->whereNotNull('resident_message')->where('resident_message', '<>', '')
                            ->whereHas('appointment', fn (Builder $query): Builder => $query->where('user_id', $user->id)->where('resident_id', $user->resident_id))))
                    ->orWhere(fn (Builder $query): Builder => $query->where('kind', 'activity')->whereIn('source_id', Activity::query()->select('id')));
            } else {
                $query->orWhere(fn (Builder $query): Builder => $query->where('kind', 'message_request')->whereIn('source_id',
                    $this->messaging->requests($user)->select('id')));
            }
        });
    }

    public function readMessages(User $user, Conversation $conversation, int $lastId): void
    {
        $this->base()->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)
            ->where('kind', 'message')->whereNull('read_at')->whereIn('source_id', $conversation->messages()->where('id', '<=', $lastId)->select('id'))
            ->toBase()->update(['read_at' => now()]);
    }

    public function readSource(User $user, string $kind, string $sourceId): void
    {
        $this->base()->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)
            ->where('kind', $kind)->where('source_id', $sourceId)->whereNull('read_at')->toBase()->update(['read_at' => now()]);
    }

    public function readReplies(User $user, string $kind, int $parentId): void
    {
        $sources = $kind === 'emergency_reply'
            ? EmergencyIncidentUpdate::query()->where('emergency_incident_id', $parentId)->select('id')
            : HealthAppointmentUpdate::query()->where('health_appointment_id', $parentId)->select('id');
        $this->visible($user)->where('kind', $kind)->whereIn('source_id', $sources)->whereNull('read_at')->toBase()->update(['read_at' => now()]);
    }

    public function displayMessage(DatabaseNotification $notification): string
    {
        $message = $notification->data['message'];

        if ($notification->kind === 'activity' && str_ends_with($message, ' (Manila).')) {
            return Str::chopEnd($message, ' (Manila).').'.';
        }

        return $message;
    }

    public function destination(DatabaseNotification $notification): string
    {
        return match ($notification->kind) {
            'announcement' => route('announcements.show', $notification->source_id),
            'message' => route('messages.show', Message::query()->findOrFail($notification->source_id)->conversation_id),
            'message_request' => route('messages.requests.show', $notification->source_id),
            'broadcast' => route('messages.broadcasts.show', $notification->source_id),
            'emergency_reply' => route('portal.emergencies.show', EmergencyIncidentUpdate::query()->findOrFail($notification->source_id)->emergency_incident_id),
            'health_reply' => route('portal.appointments.show', HealthAppointmentUpdate::query()->findOrFail($notification->source_id)->health_appointment_id),
            'activity' => route('activities.show', $notification->source_id),
            default => route('notifications.index'),
        };
    }

    private function base(): Builder
    {
        return DatabaseNotification::query()->where('type', BarangayNotification::class);
    }

    private function residents(): Builder
    {
        return User::query()->where('role', 'resident')->whereNotNull('resident_id');
    }

    private function pendingAnnouncements(): Builder
    {
        return Announcement::query()->published()->where(fn (Builder $query): Builder => $query->whereNull('notification_version')
            ->orWhereColumn('notification_version', '<>', 'version'));
    }

    private function announcementRecipients(Announcement $announcement): Builder
    {
        $roles = match ($announcement->audience) {
            'staff' => ['emergency', 'health', 'finance'],
            'residents' => ['resident'],
            default => ['emergency', 'health', 'finance', 'resident'],
        };

        return $this->messaging->activeUsers()->whereIn('role', $roles)->whereKeyNot($announcement->author_id);
    }

    private function deliver(Builder $recipients, string $kind, int|string $sourceId, string $eventKey, ?int $version = null, ?string $detail = null): int
    {
        $morph = (new User)->getMorphClass();
        $data = json_encode((new BarangayNotification($kind, $sourceId, $eventKey, $version, $detail))->data(), JSON_THROW_ON_ERROR);
        $count = 0;
        $recipients->whereNotExists(function (QueryBuilder $query) use ($morph, $eventKey): void {
            $query->selectRaw('1')->from('notifications')->whereColumn('notifiable_id', 'users.id')
                ->where('notifiable_type', $morph)->where('event_key', $eventKey);
        })->select('users.id')->chunkById(500, function (Collection $users) use ($morph, $data, $kind, $sourceId, $eventKey, $version, &$count): void {
            $now = now();
            $rows = $users->map(fn (User $user): array => [
                'id' => (string) Str::uuid(), 'type' => BarangayNotification::class,
                'notifiable_type' => $morph, 'notifiable_id' => $user->id,
                'kind' => $kind, 'source_id' => (string) $sourceId, 'source_version' => $version, 'event_key' => $eventKey,
                'data' => $data, 'read_at' => null, 'created_at' => $now, 'updated_at' => $now,
            ])->all();
            $count += DatabaseNotification::query()->insertOrIgnore($rows);
        });

        return $count;
    }
}
