<?php

namespace App\Models;

use Database\Factories\HealthAppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['service_type', 'preferred_date', 'preferred_period', 'appointment_reason', 'contact_phone'])]
#[Hidden(['appointment_reason'])]
class HealthAppointment extends Model
{
    /** @use HasFactory<HealthAppointmentFactory> */
    use HasFactory;

    public const STATUS_LABELS = ['requested' => 'Awaiting confirmation', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'declined' => 'Declined', 'cancelled' => 'Cancelled'];

    public const PERIOD_LABELS = ['morning' => 'Morning', 'afternoon' => 'Afternoon'];

    public const TRANSITIONS = [
        'requested' => ['confirmed', 'declined', 'cancelled'],
        'confirmed' => ['confirmed', 'completed', 'cancelled'],
        'completed' => [], 'declined' => [], 'cancelled' => [],
    ];

    protected $attributes = ['status' => 'requested', 'version' => 1];

    protected function casts(): array
    {
        return ['preferred_date' => 'date', 'scheduled_at' => 'datetime', 'appointment_reason' => 'encrypted', 'version' => 'integer'];
    }

    protected function reference(): Attribute
    {
        return Attribute::make(get: fn (): string => 'AP-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(HealthAppointmentUpdate::class);
    }

    public function logUpdate(User $actor): void
    {
        $this->updates()->create([
            'user_id' => $actor->id, 'status' => $this->status,
            'scheduled_at' => $this->scheduled_at, 'resident_message' => $this->resident_message,
        ]);
    }
}
