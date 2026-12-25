<?php

namespace App\Modules\Identity;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/** Finds the signed-in user before the business is known. */
class UnscopedUserProvider extends EloquentUserProvider
{
    protected function newModelQuery($model = null)
    {
        return parent::newModelQuery($model)->withoutGlobalScope(MemberScope::class);
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
        $this->asPerson($user, fn () => parent::updateRememberToken($user, $token));
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void
    {
        $this->asPerson($user, fn () => parent::rehashPasswordIfRequired($user, $credentials, $force));
    }

    private function asPerson(Authenticatable $user, \Closure $write): void
    {
        app(IdentityLookup::class)->asMember($user, $write);
    }
}
