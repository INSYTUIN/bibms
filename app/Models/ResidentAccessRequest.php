<?php

namespace App\Models;

use Database\Factories\ResidentAccessRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['birth_date', 'address', 'contact_phone'])]
class ResidentAccessRequest extends Model
{
    /** @use HasFactory<ResidentAccessRequestFactory> */
    use HasFactory;

    public const STATUS_LABELS = ['pending' => 'Awaiting verification', 'approved' => 'Approved', 'declined' => 'Declined'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
