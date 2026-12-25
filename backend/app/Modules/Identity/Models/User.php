<?php

namespace App\Modules\Identity\Models;

use App\Modules\Access\Models\Role;
use App\Modules\Tenancy\BelongsToTenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    use BelongsToTenant, HasApiTokens, Notifiable;

    protected $fillable = ['name', 'email', 'mobile', 'password', 'language', 'is_active', 'must_change_password'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['is_active' => true, 'must_change_password' => false, 'language' => 'en'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            // Queries across users start from an empty model, which has no tenant of its own.
            ->withPivotValue('tenant_id', $this->tenant_id ?? app(TenantContext::class)->id());
    }

    public function isOwner(): bool
    {
        return $this->roles->contains('is_owner', true);
    }
}
