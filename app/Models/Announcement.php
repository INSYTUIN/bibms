<?php

namespace App\Models;

use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'body', 'audience'])]
class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory, SoftDeletes;

    public const DEPARTMENTS = ['general' => 'Barangay administration', 'emergency' => 'Emergency services', 'health' => 'Health services', 'finance' => 'Finance & budget'];

    public const AUDIENCES = ['staff' => 'Staff only', 'residents' => 'Residents only', 'both' => 'Staff and residents'];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'version' => 'integer', 'notification_version' => 'integer'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(AnnouncementImage::class)->orderBy('id');
    }

    public function manageableBy(User $user): bool
    {
        return $user->role === 'admin' || (in_array($user->role, ['emergency', 'health', 'finance'], true)
            && $this->author_id === $user->id && $this->department === $user->role);
    }

    #[Scope]
    protected function published(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $user): Builder
    {
        if ($user->role === 'admin') {
            return $query;
        }
        if (in_array($user->role, ['emergency', 'health', 'finance'], true)) {
            return $query->where(function (Builder $visibility) use ($user): void {
                $visibility->where(fn (Builder $published): Builder => $published->published()->whereIn('audience', ['staff', 'both']))
                    ->orWhere(fn (Builder $own): Builder => $own->where('author_id', $user->id)->where('department', $user->role));
            });
        }
        if ($user->can('access-portal')) {
            return $query->published()->whereIn('audience', ['residents', 'both']);
        }

        return $query->whereRaw('1 = 0');
    }
}
