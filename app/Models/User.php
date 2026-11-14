<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const STAFF_ROLE_LABELS = [
        'admin' => 'Administrator',
        'emergency' => 'Emergency staff',
        'health' => 'Health staff',
        'finance' => 'Finance staff',
        'pending' => 'Access pending',
    ];

    public const ROLE_LABELS = [...self::STAFF_ROLE_LABELS, 'resident' => 'Resident'];

    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    public function accessRequest(): HasOne
    {
        return $this->hasOne(ResidentAccessRequest::class);
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
