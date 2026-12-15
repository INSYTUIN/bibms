<?php

namespace App\Models;

use App\RegistryId;
use Database\Factories\ResidentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['household_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'birth_date', 'sex', 'civil_status', 'contact_phone'])]
#[Hidden(['portal_registration_hash'])]
class Resident extends Model
{
    /** @use HasFactory<ResidentFactory> */
    use HasFactory;

    public const SEX_OPTIONS = ['Female', 'Male', 'Prefer not to say'];

    public const CIVIL_STATUS_OPTIONS = ['Single', 'Married', 'Widowed', 'Separated', 'Prefer not to say'];

    protected static function booted(): void
    {
        static::created(function (Resident $resident): void {
            $resident->household()->firstOrFail()->assignHouseheadIfVacant();
        });

        static::updating(function (Resident $resident): void {
            if ($resident->isDirty('household_id')) {
                $resident->is_househead = null;
            }
        });

        static::updated(function (Resident $resident): void {
            if ($resident->wasChanged('household_id')) {
                Household::query()->whereKey([$resident->getOriginal('household_id'), $resident->household_id])
                    ->each(fn (Household $household) => $household->assignHouseheadIfVacant());
            }
        });

        static::deleted(function (Resident $resident): void {
            $resident->household()->firstOrFail()->assignHouseheadIfVacant();
        });
    }

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'portal_registration_expires_at' => 'datetime', 'is_househead' => 'boolean'];
    }

    public function clearPortalRegistration(): void
    {
        $this->portal_registration_hash = null;
        $this->portal_registration_expires_at = null;
    }

    public function acceptsPortalRegistration(string $hash): bool
    {
        return $this->portal_registration_hash !== null
            && $this->portal_registration_expires_at?->isFuture()
            && hash_equals($this->portal_registration_hash, $hash)
            && ! $this->account()->exists();
    }

    public function account(): HasOne
    {
        return $this->hasOne(User::class);
    }

    protected function reference(): Attribute
    {
        return Attribute::make(get: fn (): ?string => $this->id ? RegistryId::resident($this->id) : null);
    }

    #[Scope]
    protected function matchingNameOrId(Builder $query, string $term): void
    {
        $query->whereLike('first_name', '%'.$term.'%')
            ->orWhereLike('middle_name', '%'.$term.'%')
            ->orWhereLike('last_name', '%'.$term.'%')
            ->orWhereLike('suffix', '%'.$term.'%');
        if ($id = RegistryId::parse($term, 'RES')) {
            $query->orWhere('residents.id', $id);
        }
    }

    #[Scope]
    protected function matchingPerson(Builder $query, Resident $person): void
    {
        foreach (['first_name', 'middle_name', 'last_name', 'suffix'] as $column) {
            if ($person->{$column} === null) {
                $query->whereNull($column);
            } else {
                $query->whereRaw('lower('.$column.') = lower(?)', [$person->{$column}]);
            }
        }
        if ($person->birth_date) {
            $query->whereDate('birth_date', $person->birth_date->toDateString());
        } else {
            $query->whereNull('birth_date');
        }
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function evacuationStays(): HasMany
    {
        return $this->hasMany(EvacuationStay::class);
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
