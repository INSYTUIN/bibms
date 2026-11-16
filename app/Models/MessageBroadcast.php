<?php

namespace App\Models;

use Database\Factories\MessageBroadcastFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Hidden(['subject', 'body', 'client_token'])]
class MessageBroadcast extends Model
{
    /** @use HasFactory<MessageBroadcastFactory> */
    use HasFactory, HasUuids;

    public const AUDIENCES = ['everyone' => 'Everyone', 'staff' => 'Staff and administrators', 'residents' => 'Residents'];

    protected function casts(): array
    {
        return ['subject' => 'encrypted', 'body' => 'encrypted', 'recipient_count' => 'integer'];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(MessageBroadcastRecipient::class);
    }
}
