<?php

namespace App\Models;

use App\RegistryId;
use Database\Factories\PurokFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['name', 'leader_name', 'contact_phone', 'description'])]
class Purok extends Model
{
    /** @use HasFactory<PurokFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (Purok $purok): void {
            $purok->name = RegistryId::purokName($purok->name);
            $purok->name_key = mb_strtolower($purok->name);
        });
    }

    protected function reference(): Attribute
    {
        return Attribute::make(get: fn (): ?string => $this->id ? RegistryId::purok($this->id) : null);
    }

    public function households(): HasMany
    {
        return $this->hasMany(Household::class);
    }

    public function residents(): HasManyThrough
    {
        return $this->hasManyThrough(Resident::class, Household::class);
    }
}
