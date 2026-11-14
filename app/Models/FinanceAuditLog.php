<?php

namespace App\Models;

use Database\Factories\FinanceAuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['budget_id', 'user_id', 'event_type', 'snapshot'])]
class FinanceAuditLog extends Model
{
    /** @use HasFactory<FinanceAuditLogFactory> */
    use HasFactory;

    public const EVENT_LABELS = [
        'budget_created' => 'Budget created', 'budget_updated' => 'Budget updated',
        'transaction_posted' => 'Entry posted', 'transaction_voided' => 'Entry voided',
    ];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
