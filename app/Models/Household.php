<?php

namespace App\Models;

use App\RecordOrder;
use App\RegistryId;
use Database\Factories\HouseholdFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

#[Fillable(['household_no', 'purok_id', 'survey_date'])]
class Household extends Model
{
    /** @use HasFactory<HouseholdFactory> */
    use HasFactory;

    public const NUMBER_RULES = ['bail', 'required', 'string', 'regex:'.RegistryId::HOUSEHOLD_PATTERN];

    public const INVALID_NUMBER = 'Use the survey house number from 1 to 9999, for example 12 or HH-0012.';

    public const DUPLICATE_NUMBER = 'This house number is already registered in Barangay Balutakay. Check the household register before adding another house.';

    protected static function booted(): void
    {
        static::saving(function (Household $household): void {
            if ($household->exists && ! $household->isDirty('household_no')) {
                return;
            }
            $number = RegistryId::household((string) $household->household_no);
            if ($number === null) {
                throw ValidationException::withMessages(['household_no' => self::INVALID_NUMBER]);
            }
            $household->household_no = $number;
        });
    }

    protected function numberLabel(): Attribute
    {
        return Attribute::make(get: fn (): string => $this->household_no ?? 'Review needed · '.($this->legacy_household_no ?? 'Record #'.$this->id));
    }

    protected function casts(): array
    {
        return ['survey_date' => 'date'];
    }

    public function purok(): BelongsTo
    {
        return $this->belongsTo(Purok::class);
    }

    public function residents(): HasMany
    {
        return $this->hasMany(Resident::class);
    }

    public function househead(): HasOne
    {
        return $this->hasOne(Resident::class)->where('is_househead', true);
    }

    public function assignHouseheadIfVacant(): void
    {
        if ($this->househead()->exists()) {
            return;
        }

        $first = $this->residents()->oldest('id')->first();
        if ($first !== null) {
            $first->is_househead = true;
            $first->save();
        }
    }

    protected function optionLabel(): Attribute
    {
        return Attribute::make(get: fn (): string => $this->number_label.' — '.$this->purok->name);
    }

    #[Scope]
    protected function matching(Builder $query, string $search): void
    {
        foreach (preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(function (Builder $household) use ($term): void {
                $household->whereLike('household_no', '%'.$term.'%')
                    ->orWhere(fn (Builder $pending): Builder => $pending->whereNull('household_no')->whereLike('legacy_household_no', '%'.$term.'%'))
                    ->orWhereHas('purok', fn (Builder $purok): Builder => $purok->whereLike('name', '%'.$term.'%'))
                    ->orWhereHas('residents', fn (Builder $resident): Builder => $resident->matchingNameOrId($term));
                if ($id = RegistryId::parse($term, 'PRK')) {
                    $household->orWhere('purok_id', $id);
                }
            });
        }
    }

    public static function registerOrder(): RecordOrder
    {
        return new RecordOrder([
            'number' => ['Household ID', ['household_no' => 'asc', 'id' => 'asc']],
            'most_residents' => ['Most residents', ['residents_count' => 'desc', 'household_no' => 'asc', 'id' => 'asc']],
            'newest_survey' => ['Most recent survey', ['survey_date' => 'desc', 'household_no' => 'asc', 'id' => 'asc']],
        ]);
    }

    #[Scope]
    protected function byHouseNumber(Builder $query): void
    {
        $query->orderBy('household_no')->orderBy('id');
    }
}
