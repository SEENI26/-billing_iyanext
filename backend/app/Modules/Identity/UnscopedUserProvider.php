<?php

namespace App\Modules\Identity;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantScope;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/** Finds the signed-in user before the business is known. */
class UnscopedUserProvider extends EloquentUserProvider
{
    protected function newModelQuery($model = null)
    {
        return parent::newModelQuery($model)->withoutGlobalScope(TenantScope::class);
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
        $this->asOwner($user, fn () => parent::updateRememberToken($user, $token));
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void
    {
        $this->asOwner($user, fn () => parent::rehashPasswordIfRequired($user, $credentials, $force));
    }

    private function asOwner(Authenticatable $user, \Closure $write): void
    {
        app(TenantContext::class)->run(Tenant::findOrFail($user->tenant_id), $write);
    }
}
