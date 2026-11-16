<?php

namespace App\Models;

use Database\Factories\RecordDeletionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['actor_id', 'type', 'record_ids', 'record_count'])]
class RecordDeletion extends Model
{
    /** @use HasFactory<RecordDeletionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['record_ids' => 'array', 'record_count' => 'integer', 'actor_id' => 'integer'];
    }
}
