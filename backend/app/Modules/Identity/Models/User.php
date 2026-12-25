<?php

namespace App\Modules\Identity\Models;

use App\Modules\Access\Models\Role;
use App\Modules\Identity\MemberScope;
use App\Modules\Tenancy\CrossTenantWrite;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/** A person. What they are in a business is their membership and their roles there. */
class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, Notifiable;

    protected $fillable = ['name', 'login_id', 'email', 'mobile', 'password', 'language', 'must_change_password'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['must_change_password' => false, 'language' => 'en'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'email_verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new MemberScope);

        // A person is always added to the business in context.
        static::creating(fn () => app(TenantContext::class)->id());
        static::created(fn (self $user) => Membership::create(['user_id' => $user->id]));

        // Eloquent saves and deletes a loaded person by id alone, so it is checked here as well.
        $guard = function (self $user): void {
            if ($user->exists && ! Membership::where('user_id', $user->id)->exists()) {
                throw new CrossTenantWrite(self::class);
            }
        };
        static::updating($guard);
        static::deleting($guard);
    }

    /** In the business in context. */
    public function membership(): HasOne
    {
        return $this->hasOne(Membership::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withPivotValue('tenant_id', app(TenantContext::class)->id());
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereHas('membership', fn ($q) => $q->where('status', 'active'));
    }

    public function getIsActiveAttribute(): bool
    {
        return (bool) $this->membership?->isActive();
    }

    public function isOwner(): bool
    {
        return $this->roles->contains('is_owner', true);
    }
}
