<?php

namespace App\Models;

use Database\Factories\ResidentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['household_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'birth_date', 'sex', 'civil_status', 'contact_phone'])]
class Resident extends Model
{
    /** @use HasFactory<ResidentFactory> */
    use HasFactory;

    public const SEX_OPTIONS = ['Female', 'Male', 'Prefer not to say'];

    public const CIVIL_STATUS_OPTIONS = ['Single', 'Married', 'Widowed', 'Separated', 'Prefer not to say'];

    protected function casts(): array
    {
        return ['birth_date' => 'date'];
    }

    public function account(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function healthRecords(): HasMany
    {
        return $this->hasMany(HealthRecord::class);
    }

    protected function fullName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => implode(' ', array_filter(
                [$this->first_name, $this->middle_name, $this->last_name, $this->suffix],
                fn (?string $part): bool => $part !== null && $part !== ''
            ))
        );
    }
}
