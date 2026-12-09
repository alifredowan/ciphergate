<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    // 'role' is deliberately not fillable: it can never come from a request.
    protected $fillable = [
        'name', 'username', 'email', 'password', 'totp_secret', 'totp_enabled', 'totp_counter',
        'public_key', 'private_key', 'private_key_recovery', 'password_changed_at',
    ];

    protected $hidden = ['password', 'totp_secret', 'private_key', 'private_key_recovery', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'totp_secret' => 'encrypted',
            'totp_enabled' => 'boolean',
            'public_key' => 'array',
            'password_changed_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function getRememberTokenName()
    {
        return ''; // no "remember me": sessions expire
    }

    public function devices()
    {
        return $this->hasMany(Device::class);
    }

    public function loginEvents()
    {
        return $this->hasMany(LoginEvent::class);
    }

    public function vaultItems()
    {
        return $this->hasMany(VaultItem::class);
    }
}
