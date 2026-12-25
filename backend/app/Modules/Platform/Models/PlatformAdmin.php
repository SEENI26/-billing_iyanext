<?php

namespace App\Modules\Platform\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class PlatformAdmin extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $hidden = ['password', 'remember_token', 'totp_secret'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'totp_secret' => 'encrypted', 'totp_confirmed_at' => 'datetime', 'last_login_at' => 'datetime'];
    }
}
