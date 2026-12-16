<?php

namespace App\Models;

use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'category', 'starts_at', 'location', 'description', 'ideal_headcount'])]
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory, SoftDeletes;

    public const CATEGORIES = [
        'health' => ['label' => 'Health & wellness', 'icon' => 'heart', 'tone' => 'rose'],
        'community' => ['label' => 'Community affairs', 'icon' => 'people', 'tone' => 'blue'],
        'emergency' => ['label' => 'Disaster preparedness', 'icon' => 'shield', 'tone' => 'amber'],
        'finance' => ['label' => 'Finance & projects', 'icon' => 'wallet', 'tone' => 'amber'],
        'other' => ['label' => 'Other activity', 'icon' => 'calendar', 'tone' => 'blue'],
    ];

    public const DEFAULT_IDEAL_HEADCOUNT = 20;

    public const HEADCOUNT_RULES = ['nullable', 'integer', 'between:1,4294967295'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ideal_headcount' => 'integer'];
    }

    #[Scope]
    protected function upcoming(Builder $query): Builder
    {
        return $query->where('starts_at', '>=', now('UTC')->startOfMinute());
    }

    #[Scope]
    protected function withParticipation(Builder $query, ?int $residentId): Builder
    {
        $query->withCount('participants');
        if ($residentId !== null) {
            $query->withExists(['participants as has_joined' => fn (Builder $residents): Builder => $residents->whereKey($residentId)]);
        }

        return $query;
    }

    public function acceptsSignups(): bool
    {
        return $this->starts_at->gte(now('UTC')->startOfMinute());
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(Resident::class)->withTimestamps();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
