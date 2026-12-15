<?php

namespace App\Models;

use Database\Factories\EvacuationCenterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'address', 'latitude', 'longitude', 'capacity', 'is_open'])]
#[Hidden(['attendance_key'])]
class EvacuationCenter extends Model
{
    /** @use HasFactory<EvacuationCenterFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (EvacuationCenter $center): void {
            $center->rotateAttendanceKey();
        });
    }

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'capacity' => 'integer',
            'is_open' => 'boolean',
        ];
    }

    protected function reference(): Attribute
    {
        return Attribute::make(get: fn (): string => sprintf('EV-%04d', $this->id));
    }

    public function rotateAttendanceKey(): void
    {
        $this->attendance_key = bin2hex(random_bytes(32));
    }

    public function stays(): HasMany
    {
        return $this->hasMany(EvacuationStay::class);
    }

    public function occupants(): HasMany
    {
        return $this->stays()->whereNull('checked_out_at');
    }

    protected function mapUrl(): Attribute
    {
        return Attribute::make(get: fn (): string => 'https://www.openstreetmap.org/?'.http_build_query([
            'mlat' => $this->latitude,
            'mlon' => $this->longitude,
        ]).'#map=17/'.$this->latitude.'/'.$this->longitude);
    }
}
