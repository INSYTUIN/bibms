<?php

namespace App\Models;

use Database\Factories\AnnouncementImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['path', 'mime_type'])]
#[Hidden(['path'])]
class AnnouncementImage extends Model
{
    /** @use HasFactory<AnnouncementImageFactory> */
    use HasFactory, SoftDeletes;

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }
}
