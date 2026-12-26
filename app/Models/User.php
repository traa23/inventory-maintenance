<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'departemen', 'aktif'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const SUPER_ADMIN_EMAIL = 'admin@besmindo.com';

    /**
     * Determine whether the user is the super administrator.
     */
    public function isSuperAdmin(): bool
    {
        return $this->email === self::SUPER_ADMIN_EMAIL;
    }

    /**
     * Determine whether the user may change master data, correct stock, reverse transactions and export reports.
     */
    public function canManageInventory(): bool
    {
        return $this->isSuperAdmin() || in_array($this->role, ['admin', 'supervisor'], true);
    }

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
            'aktif' => 'boolean',
        ];
    }
}
