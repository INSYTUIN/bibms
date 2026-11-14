<?php

namespace App\Models;

use Database\Factories\HealthRecordUpdateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'event_type', 'notes', 'snapshot'])]
#[Hidden(['notes', 'snapshot'])]
class HealthRecordUpdate extends Model
{
    /** @use HasFactory<HealthRecordUpdateFactory> */
    use HasFactory;

    public const EVENT_LABELS = ['created' => 'Visit recorded', 'details_updated' => 'Visit details updated', 'follow_up' => 'Follow-up updated'];

    protected function casts(): array
    {
        return ['notes' => 'encrypted', 'snapshot' => 'encrypted:array'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(HealthRecord::class, 'health_record_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
