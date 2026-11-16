<?php

namespace App\Models;

use Database\Factories\FinanceTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['type', 'transaction_date', 'description', 'party_name', 'reference_no', 'notes'])]
class FinanceTransaction extends Model
{
    /** @use HasFactory<FinanceTransactionFactory> */
    use HasFactory, SoftDeletes;

    public const TYPE_LABELS = ['income' => 'Collection', 'expense' => 'Expense'];

    public const STATUS_LABELS = ['posted' => 'Posted', 'voided' => 'Voided'];

    protected $attributes = ['status' => 'posted'];

    protected function casts(): array
    {
        return ['transaction_date' => 'date', 'amount_cents' => 'integer', 'voided_at' => 'datetime'];
    }

    protected function reference(): Attribute
    {
        return Attribute::make(get: fn (): string => 'FT-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT));
    }

    #[Scope]
    protected function posted(Builder $query): Builder
    {
        return $query->where('status', 'posted');
    }

    #[Scope]
    protected function postedExpenses(Builder $query): Builder
    {
        return $query->posted()->where('type', 'expense');
    }

    #[Scope]
    protected function forYear(Builder $query, int $year): Builder
    {
        return $query->whereBetween('transaction_date', [sprintf('%04d-01-01', $year), sprintf('%04d-12-31 23:59:59', $year)]);
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(FinanceAuditLog::class);
    }

    public function logChange(User $actor, string $event): FinanceAuditLog
    {
        return $this->auditLogs()->create([
            'budget_id' => $this->budget_id, 'user_id' => $actor->id, 'event_type' => $event,
            'snapshot' => [
                'type' => $this->type, 'transaction_date' => $this->transaction_date->toDateString(),
                'amount_cents' => $this->amount_cents, 'description' => $this->description,
                'party_name' => $this->party_name, 'reference_no' => $this->reference_no,
                'notes' => $this->notes, 'status' => $this->status, 'void_reason' => $this->void_reason,
            ],
        ]);
    }
}
