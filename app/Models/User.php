<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret'];

    protected $casts = ['password' => 'hashed', 'mfa_secret' => 'encrypted', 'active' => 'boolean'];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function allows(string $ability): bool
    {
        return $this->active && ($this->role?->permissions->contains('name', $ability) ?? false);
    }
}
