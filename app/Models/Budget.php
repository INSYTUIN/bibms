<?php

namespace App\Models;

use Database\Factories\BudgetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'fiscal_year', 'notes'])]
class Budget extends Model
{
    /** @use HasFactory<BudgetFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['allocated_cents' => 'integer', 'fiscal_year' => 'integer', 'version' => 'integer'];
    }

    #[Scope]
    protected function withExpenseTotals(Builder $query): Builder
    {
        return $query->withSum(['transactions as spent_cents' => fn (Builder $entries): Builder => $entries->postedExpenses()], 'amount_cents');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(FinanceAuditLog::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function logChange(User $actor, string $event): FinanceAuditLog
    {
        return $this->auditLogs()->create([
            'user_id' => $actor->id, 'event_type' => $event,
            'snapshot' => $this->only(['name', 'fiscal_year', 'allocated_cents', 'notes', 'version']),
        ]);
    }
}
