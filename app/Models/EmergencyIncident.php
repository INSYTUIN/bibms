<?php

namespace App\Models;

use Database\Factories\EmergencyIncidentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'category', 'priority', 'location', 'description', 'reported_at', 'household_id', 'contact_name', 'contact_phone'])]
class EmergencyIncident extends Model
{
    /** @use HasFactory<EmergencyIncidentFactory> */
    use HasFactory;

    public const CATEGORY_LABELS = [
        'flood' => 'Flood', 'fire' => 'Fire', 'landslide' => 'Landslide',
        'earthquake' => 'Earthquake', 'medical' => 'Medical assistance', 'other' => 'Other',
    ];

    public const PRIORITY_LABELS = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];

    public const STATUS_LABELS = ['open' => 'Open', 'responding' => 'Responding', 'resolved' => 'Resolved'];

    protected $attributes = ['category' => 'other', 'priority' => 'medium', 'status' => 'open'];

    protected function casts(): array
    {
        return ['reported_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    protected function reference(): Attribute
    {
        return Attribute::make(get: fn (): string => 'EM-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT));
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(EmergencyIncidentUpdate::class);
    }
}
