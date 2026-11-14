<?php

namespace App\Models;

use Database\Factories\HealthRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['resident_id', 'service_type', 'visited_on', 'provider_name', 'visit_notes', 'follow_up_on'])]
#[Hidden(['visit_notes'])]
class HealthRecord extends Model
{
    /** @use HasFactory<HealthRecordFactory> */
    use HasFactory;

    public const SERVICE_LABELS = [
        'consultation' => 'Consultation', 'vaccination' => 'Vaccination',
        'maternal_child' => 'Maternal and child care', 'wellness' => 'Wellness visit', 'other' => 'Other',
    ];

    public const FOLLOW_UP_LABELS = [
        'none' => 'Not scheduled', 'pending' => 'Pending', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
    ];

    public const FILTER_LABELS = [
        'pending' => 'Pending', 'due_today' => 'Due today', 'overdue' => 'Overdue',
        'completed' => 'Completed', 'cancelled' => 'Cancelled', 'none' => 'Not scheduled',
    ];

    protected $attributes = ['service_type' => 'consultation', 'follow_up_status' => 'none', 'version' => 1];

    protected function casts(): array
    {
        return [
            'visited_on' => 'date', 'follow_up_on' => 'date',
            'follow_up_completed_at' => 'datetime', 'visit_notes' => 'encrypted', 'version' => 'integer',
        ];
    }

    protected function reference(): Attribute
    {
        return Attribute::make(get: fn (): string => 'HR-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT));
    }

    #[Scope]
    protected function pendingFollowUps(Builder $query): Builder
    {
        return $query->where('follow_up_status', 'pending')->whereNotNull('follow_up_on');
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(HealthRecordUpdate::class);
    }

    public function logUpdate(User $actor, string $eventType, ?string $notes = null): HealthRecordUpdate
    {
        return $this->updates()->create([
            'user_id' => $actor->id, 'event_type' => $eventType, 'notes' => $notes,
            'snapshot' => [
                'resident_id' => $this->resident_id, 'service_type' => $this->service_type,
                'visited_on' => $this->visited_on->toDateString(), 'provider_name' => $this->provider_name,
                'visit_notes' => $this->visit_notes, 'follow_up_on' => $this->follow_up_on?->toDateString(),
                'follow_up_status' => $this->follow_up_status,
                'follow_up_completed_at' => $this->follow_up_completed_at?->toIso8601String(),
                'version' => $this->version,
            ],
        ]);
    }
}
