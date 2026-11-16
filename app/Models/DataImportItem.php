<?php

namespace App\Models;

use Database\Factories\DataImportItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['type', 'fingerprint', 'record_id'])]
class DataImportItem extends Model
{
    /** @use HasFactory<DataImportItemFactory> */
    use HasFactory;

    public function dataImport(): BelongsTo
    {
        return $this->belongsTo(DataImport::class);
    }
}
