<?php

namespace App\Models;

use Database\Factories\HealthAppointmentUpdateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'status', 'scheduled_at', 'resident_message'])]
class HealthAppointmentUpdate extends Model
{
    /** @use HasFactory<HealthAppointmentUpdateFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime'];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(HealthAppointment::class, 'health_appointment_id');
    }
}
