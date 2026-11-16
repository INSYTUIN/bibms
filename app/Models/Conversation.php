<?php

namespace App\Models;

use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Hidden(['subject', 'request_reason', 'review_note'])]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory, HasUuids;

    public const STATUSES = ['pending' => 'Awaiting approval', 'approved' => 'Approved', 'declined' => 'Declined', 'revoked' => 'Permission withdrawn'];

    protected $attributes = ['status' => 'approved', 'version' => 1, 'last_message_id' => 0, 'one_last_read_id' => 0, 'two_last_read_id' => 0];

    protected function casts(): array
    {
        return [
            'subject' => 'encrypted', 'request_reason' => 'encrypted', 'review_note' => 'encrypted',
            'requested_at' => 'datetime', 'reviewed_at' => 'datetime', 'last_message_at' => 'datetime',
            'version' => 'integer', 'last_message_id' => 'integer',
            'one_last_read_id' => 'integer', 'two_last_read_id' => 'integer',
        ];
    }

    public function userOne(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_one_id');
    }

    public function userTwo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_two_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function includes(User $user): bool
    {
        return in_array($user->id, [$this->user_one_id, $this->user_two_id], true);
    }

    public function other(User $user): User
    {
        abort_unless($this->includes($user), 404);

        return $user->id === $this->user_one_id ? $this->userTwo : $this->userOne;
    }

    public function readColumn(User $user): string
    {
        abort_unless($this->includes($user), 404);

        return $user->id === $this->user_one_id ? 'one_last_read_id' : 'two_last_read_id';
    }

    public function unreadBy(User $user): bool
    {
        return $this->last_message_id > $this->{$this->readColumn($user)};
    }

    #[Scope]
    protected function forUser(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query->where('user_one_id', $user->id)->orWhere('user_two_id', $user->id));
    }

    #[Scope]
    protected function unreadFor(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query
            ->where(fn (Builder $query): Builder => $query->where('user_one_id', $user->id)->whereColumn('last_message_id', '>', 'one_last_read_id'))
            ->orWhere(fn (Builder $query): Builder => $query->where('user_two_id', $user->id)->whereColumn('last_message_id', '>', 'two_last_read_id')));
    }
}
