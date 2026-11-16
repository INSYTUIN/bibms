<?php

namespace App;

use App\Models\Conversation;
use App\Models\EmergencyIncident;
use App\Models\HealthAppointment;
use App\Models\HealthRecord;
use App\Models\Message;
use App\Models\MessageBroadcast;
use App\Models\MessageBroadcastRecipient;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Messaging
{
    public const STAFF_ROLES = ['admin', 'emergency', 'health', 'finance'];

    public function active(User $user): bool
    {
        return in_array($user->role, self::STAFF_ROLES, true)
            || ($user->role === 'resident' && $user->resident_id !== null);
    }

    public function activeUsers(): Builder
    {
        return User::query()->where(fn (Builder $query): Builder => $query
            ->whereIn('role', self::STAFF_ROLES)
            ->orWhere(fn (Builder $query): Builder => $query->where('role', 'resident')->whereNotNull('resident_id')));
    }

    public function contacts(User $actor): Builder
    {
        $query = $this->activeUsers()->whereKeyNot($actor->id);
        if ($actor->role === 'admin') {
            return $query;
        }
        if ($actor->role === 'resident') {
            return $query->whereIn('role', self::STAFF_ROLES);
        }

        return $query->where(function (Builder $query) use ($actor): void {
            $query->whereIn('role', self::STAFF_ROLES)
                ->orWhereIn('id', Conversation::query()->where('status', 'approved')
                    ->forUser($actor)->select('resident_user_id'));
            if ($actor->role === 'emergency') {
                $query->orWhereIn('id', EmergencyIncident::query()->select('reporter_user_id')->whereNotNull('reporter_user_id'));
            }
            if ($actor->role === 'health') {
                $query->orWhereIn('resident_id', HealthAppointment::query()->select('resident_id'))
                    ->orWhereIn('resident_id', HealthRecord::query()->select('resident_id'));
            }
        });
    }

    public function canContact(User $actor, User $recipient): bool
    {
        return $this->active($actor) && $this->active($recipient) && ! $actor->is($recipient)
            && $this->contacts($actor)->whereKey($recipient->id)->exists();
    }

    public function canSend(User $actor, Conversation $conversation): bool
    {
        if (! in_array($actor->id, [$conversation->user_one_id, $conversation->user_two_id], true) || ! $this->active($actor)) {
            return false;
        }
        $recipient = $conversation->other($actor);
        if (! $this->active($recipient) || $conversation->status !== 'approved') {
            return false;
        }
        if ($actor->role === 'resident' || $recipient->role === 'resident') {
            $resident = $actor->role === 'resident' ? $actor : $recipient;
            $staff = $actor->role === 'resident' ? $recipient : $actor;

            return $conversation->resident_user_id === $resident->id && in_array($staff->role, self::STAFF_ROLES, true);
        }

        return in_array($actor->role, self::STAFF_ROLES, true) && in_array($recipient->role, self::STAFF_ROLES, true);
    }

    public function mayReview(User $actor, Conversation $conversation): bool
    {
        return $conversation->requested_at !== null && $conversation->resident_user_id !== null
            && ($actor->role === 'admin' || ($actor->id !== $conversation->resident_user_id
                && in_array($actor->id, [$conversation->user_one_id, $conversation->user_two_id], true)
                && in_array($actor->role, self::STAFF_ROLES, true)));
    }

    public function requests(User $actor): Builder
    {
        $query = Conversation::query()->whereNotNull('requested_at')->whereNotNull('resident_user_id');
        if ($actor->role !== 'admin') {
            $query->forUser($actor);
        }

        return $query;
    }

    /** @return array{conversations: int, broadcasts: int, requests: int, total: int} */
    public function unread(User $actor): array
    {
        $conversations = Conversation::query()->unreadFor($actor)->count();
        $broadcasts = MessageBroadcastRecipient::query()->where('user_id', $actor->id)->whereNull('read_at')->count();
        $requests = $actor->role === 'resident' ? 0 : $this->requests($actor)->where('status', 'pending')->count();

        return compact('conversations', 'broadcasts', 'requests') + ['total' => $conversations + $broadcasts + $requests];
    }

    public function start(User $actor, User $recipient, string $subject, string $content, ?string $token): Conversation
    {
        return $this->withUsers([$actor->id, $recipient->id], function (array $users) use ($actor, $recipient, $subject, $content, $token): Conversation {
            $actor = $users[$actor->id];
            $recipient = $users[$recipient->id];
            abort_unless($this->canContact($actor, $recipient), 403);
            $conversation = $this->pair($actor, $recipient);

            if ($actor->role === 'resident') {
                if ($conversation?->status === 'approved') {
                    return $conversation;
                }
                if ($conversation?->status === 'pending') {
                    throw ValidationException::withMessages(['request_reason' => 'A request is already awaiting approval.']);
                }
                if ($conversation?->requested_at?->isAfter(now()->subDay())) {
                    throw ValidationException::withMessages(['request_reason' => 'Please wait 24 hours after your last request before requesting again.']);
                }
                $conversation ??= $this->newPair($actor, $recipient);
                $conversation->forceFill([
                    'subject' => $subject, 'request_reason' => $content, 'status' => 'pending',
                    'requested_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null,
                    'version' => $conversation->exists ? $conversation->version + 1 : 1,
                ])->save();

                return $conversation;
            }

            return $this->openAndSend($actor, $recipient, $conversation, $subject, $content, $token);
        });
    }

    public function send(User $actor, Conversation $conversation, string $body, string $token): Message
    {
        return $this->withUsers([$actor->id, $conversation->user_one_id, $conversation->user_two_id], function (array $users) use ($actor, $conversation, $body, $token): Message {
            $conversation = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $actor = $users[$actor->id];
            $conversation->setRelation('userOne', $users[$conversation->user_one_id]);
            $conversation->setRelation('userTwo', $users[$conversation->user_two_id]);
            abort_unless($this->canSend($actor, $conversation), 403);

            return $this->append($conversation, $actor, $body, $token);
        });
    }

    public function review(User $actor, Conversation $conversation, string $decision, int $version, ?string $note): Conversation
    {
        return $this->withUsers([$actor->id, $conversation->user_one_id, $conversation->user_two_id], function (array $users) use ($actor, $conversation, $decision, $version, $note): Conversation {
            $conversation = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $actor = $users[$actor->id];
            abort_unless($this->active($actor) && $this->mayReview($actor, $conversation), 403);
            $resident = $users[$conversation->resident_user_id];
            $recipientId = $conversation->user_one_id === $resident->id ? $conversation->user_two_id : $conversation->user_one_id;
            abort_unless($resident->role === 'resident' && $this->active($resident)
                && in_array($users[$recipientId]->role, self::STAFF_ROLES, true), 403);

            if ($conversation->version !== $version) {
                throw ValidationException::withMessages(['decision' => 'This request has changed. Refresh the page before reviewing it.']);
            }
            $allowed = $conversation->status === 'pending' ? ['approved', 'declined']
                : ($conversation->status === 'approved' ? ['revoked'] : []);
            if (! in_array($decision, $allowed, true)) {
                throw ValidationException::withMessages(['decision' => 'That decision is no longer available.']);
            }
            $conversation->forceFill([
                'status' => $decision, 'reviewed_by' => $actor->id, 'reviewed_at' => now(),
                'review_note' => $note, 'version' => $conversation->version + 1,
            ])->save();
            $this->append($conversation, null, 'Message request '.Conversation::STATUSES[$decision].'.'.($note ? "\n".$note : ''));
            if (in_array($actor->id, [$conversation->user_one_id, $conversation->user_two_id], true)) {
                $this->markRead($actor, $conversation, $conversation->last_message_id);
            }

            return $conversation;
        });
    }

    public function markRead(User $actor, Conversation $conversation, int $messageId): void
    {
        abort_unless(in_array($actor->id, [$conversation->user_one_id, $conversation->user_two_id], true), 404);
        if ($messageId === 0) {
            return;
        }
        abort_unless($conversation->messages()->whereKey($messageId)->exists(), 422);
        $column = $actor->id === $conversation->user_one_id ? 'one_last_read_id' : 'two_last_read_id';
        Conversation::query()->whereKey($conversation->id)->where($column, '<', $messageId)->toBase()->update([$column => $messageId]);
        app(UserNotifications::class)->readMessages($actor, $conversation, $messageId);
    }

    public function broadcast(User $actor, string $subject, string $body, string $audience, string $token): MessageBroadcast
    {
        return $this->withUsers([$actor->id], function (array $users) use ($actor, $subject, $body, $audience, $token): MessageBroadcast {
            $actor = $users[$actor->id];
            abort_unless($actor->role === 'admin', 403);
            $previous = MessageBroadcast::query()->where('sender_id', $actor->id)->where('client_token', $token)->first();
            if ($previous) {
                if ($previous->subject !== $subject || $previous->body !== $body || $previous->audience !== $audience) {
                    throw ValidationException::withMessages(['body' => 'This form has already been sent. Open a new message form.']);
                }

                return $previous;
            }
            $broadcast = new MessageBroadcast;
            $broadcast->forceFill(['sender_id' => $actor->id, 'subject' => $subject, 'body' => $body, 'audience' => $audience, 'client_token' => $token])->save();
            $recipients = $this->activeUsers()->whereKeyNot($actor->id);
            if ($audience === 'residents') {
                $recipients->where('role', 'resident');
            } elseif ($audience === 'staff') {
                $recipients->whereIn('role', self::STAFF_ROLES);
            }
            $count = 0;
            $recipients->select('id')->chunkById(500, function (Collection $users) use ($broadcast, &$count): void {
                $now = now();
                $rows = $users->map(fn (User $user): array => [
                    'message_broadcast_id' => $broadcast->id, 'user_id' => $user->id,
                    'created_at' => $now, 'updated_at' => $now,
                ])->all();
                MessageBroadcastRecipient::query()->insert($rows);
                $count += count($rows);
            });
            if ($count === 0) {
                throw ValidationException::withMessages(['audience' => 'There are no active accounts in this audience.']);
            }
            $broadcast->forceFill(['recipient_count' => $count])->save();

            return $broadcast;
        });
    }

    public function replyToBroadcast(User $actor, MessageBroadcast $broadcast, string $body, string $token): Conversation
    {
        return $this->withUsers([$actor->id, $broadcast->sender_id], function (array $users) use ($actor, $broadcast, $body, $token): Conversation {
            $actor = $users[$actor->id];
            $sender = $users[$broadcast->sender_id];
            abort_unless($this->active($actor) && $this->active($sender)
                && in_array($sender->role, self::STAFF_ROLES, true)
                && $broadcast->recipients()->where('user_id', $actor->id)->exists(), 403);

            return $this->openAndSend($actor, $sender, $this->pair($actor, $sender), 'Re: '.$broadcast->subject, $body, $token, $sender);
        });
    }

    /**
     * @param  list<int>  $ids
     * @param  Closure(array<int, User>): mixed  $callback
     */
    private function withUsers(array $ids, Closure $callback): mixed
    {
        return DB::transaction(function () use ($ids, $callback): mixed {
            $users = User::query()->whereKey(array_unique($ids))->orderBy('id')->lockForUpdate()->get()->keyBy('id')->all();
            abort_unless(count($users) === count(array_unique($ids)), 404);

            return $callback($users);
        }, 3);
    }

    private function pair(User $actor, User $recipient): ?Conversation
    {
        return Conversation::query()->where('user_one_id', min($actor->id, $recipient->id))
            ->where('user_two_id', max($actor->id, $recipient->id))->lockForUpdate()->first();
    }

    private function newPair(User $actor, User $recipient): Conversation
    {
        return (new Conversation)->forceFill([
            'user_one_id' => min($actor->id, $recipient->id), 'user_two_id' => max($actor->id, $recipient->id),
            'resident_user_id' => $actor->role === 'resident' ? $actor->id : ($recipient->role === 'resident' ? $recipient->id : null),
        ]);
    }

    private function openAndSend(User $actor, User $recipient, ?Conversation $conversation, string $subject, string $body, ?string $token, ?User $permissionFrom = null): Conversation
    {
        $conversation ??= $this->newPair($actor, $recipient);
        if ($this->replayedMessage($conversation, $actor, $body, $token)) {
            return $conversation;
        }
        if (! $conversation->exists) {
            $conversation->forceFill(['subject' => $subject, 'status' => 'approved'])->save();
        } elseif ($conversation->status !== 'approved') {
            $conversation->forceFill(['status' => 'approved', 'reviewed_by' => ($permissionFrom ?? $actor)->id, 'reviewed_at' => now(), 'review_note' => $permissionFrom ? 'Permission granted by the broadcast sender.' : 'Permission granted by starting a conversation.', 'version' => $conversation->version + 1])->save();
            $this->append($conversation, null, 'The conversation was opened. Both participants may reply.');
        }
        $this->append($conversation, $actor, $body, $token);

        return $conversation;
    }

    private function append(Conversation $conversation, ?User $sender, string $body, ?string $token = null): Message
    {
        if ($sender && ($existing = $this->replayedMessage($conversation, $sender, $body, $token))) {
            return $existing;
        }
        $message = new Message;
        $message->forceFill([
            'conversation_id' => $conversation->id, 'sender_id' => $sender?->id,
            'body' => $body, 'kind' => $sender ? 'text' : 'system', 'client_token' => $token,
        ])->save();
        $updates = ['last_message_id' => $message->id, 'last_message_at' => $message->created_at];
        if ($sender) {
            $updates[$sender->id === $conversation->user_one_id ? 'one_last_read_id' : 'two_last_read_id'] = $message->id;
        }
        $conversation->forceFill($updates)->save();

        return $message;
    }

    private function replayedMessage(Conversation $conversation, User $sender, string $body, ?string $token): ?Message
    {
        $existing = $token ? Message::query()->where('sender_id', $sender->id)->where('client_token', $token)->first() : null;
        if ($existing && ($existing->conversation_id !== $conversation->id || $existing->body !== $body)) {
            throw ValidationException::withMessages(['body' => 'This form has already been sent. Open the conversation and use a new message form.']);
        }

        return $existing;
    }
}
