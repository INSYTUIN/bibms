<?php

namespace App\Models;

use Database\Factories\EmergencyIncidentUpdateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['event_type', 'previous_status', 'status', 'notes', 'resident_message', 'user_id'])]
class EmergencyIncidentUpdate extends Model
{
    /** @use HasFactory<EmergencyIncidentUpdateFactory> */
    use HasFactory;

    public const EVENT_LABELS = ['created' => 'Incident recorded', 'details_updated' => 'Details updated', 'response' => 'Response update'];

    public function incident(): BelongsTo
    {
        return $this->belongsTo(EmergencyIncident::class, 'emergency_incident_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
