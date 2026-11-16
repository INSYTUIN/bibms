<?php

namespace App\Models;

use Database\Factories\DataImportFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Hidden(['payload', 'errors', 'fingerprint'])]
class DataImport extends Model
{
    /** @use HasFactory<DataImportFactory> */
    use HasFactory, HasUuids;

    protected $attributes = ['status' => 'invalid'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'errors' => 'encrypted:array', 'expires_at' => 'datetime', 'completed_at' => 'datetime', 'row_count' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DataImportItem::class);
    }
}
