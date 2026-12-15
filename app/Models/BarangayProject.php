<?php

namespace App\Models;

use Database\Factories\BarangayProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['title', 'location', 'description', 'status', 'progress'])]
#[Hidden(['proof_image_path'])]
class BarangayProject extends Model
{
    /** @use HasFactory<BarangayProjectFactory> */
    use HasFactory;

    public const STATUS_LABELS = ['planned' => 'Planned', 'ongoing' => 'In progress', 'completed' => 'Completed', 'on_hold' => 'On hold'];

    protected $attributes = ['status' => 'planned', 'progress' => 0, 'version' => 1];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'progress' => 'integer', 'version' => 'integer'];
    }

    #[Scope]
    protected function published(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    #[Scope]
    protected function withPublicBudget(Builder $query): Builder
    {
        return $query->with(['budget' => function (BelongsTo $budget): void {
            $budget->select(['id', 'name', 'fiscal_year', 'allocated_cents'])->withExpenseTotals();
        }]);
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }
}
