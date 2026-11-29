<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected $attributes = [
        'active' => true,
        'preferred_locale' => 'en',
        'email_notifications' => true,
    ];

    public function mfaFingerprint(): string
    {
        return hash('sha256', $this->id.':'.$this->two_factor_secret.':'.$this->two_factor_confirmed_at?->getTimestamp());
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'is_administrator' => 'boolean',
            'email_notifications' => 'boolean',
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'password' => 'hashed',
        ];
    }
}
