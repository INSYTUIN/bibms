<?php

namespace App\Models;

use Database\Factories\EvacuationStayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['resident_id', 'active_resident_id', 'checked_in_at', 'checked_out_at', 'checked_in_by', 'checked_out_by'])]
class EvacuationStay extends Model
{
    /** @use HasFactory<EvacuationStayFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['checked_in_at' => 'datetime', 'checked_out_at' => 'datetime'];
    }

    public function evacuationCenter(): BelongsTo
    {
        return $this->belongsTo(EvacuationCenter::class);
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }
}
