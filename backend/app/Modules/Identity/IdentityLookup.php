<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\IndianMobile;
use App\Modules\Tenancy\TenantScope;

/** The only lookups of a person made before their business is known. */
class IdentityLookup
{
    public function byLogin(string $login): ?User
    {
        $login = trim($login);
        $query = User::query()->withoutGlobalScope(TenantScope::class);

        if (str_contains($login, '@')) {
            return $query->where('email', mb_strtolower($login))->first();
        }
        $mobile = IndianMobile::normalise($login);

        return $mobile ? $query->where('mobile', $mobile)->first() : null;
    }

    public function byId(int $id): ?User
    {
        return User::query()->withoutGlobalScope(TenantScope::class)->find($id);
    }

    public function emailTaken(string $email): bool
    {
        return User::query()->withoutGlobalScope(TenantScope::class)->where('email', mb_strtolower(trim($email)))->exists();
    }

    public function mobileTaken(string $mobile): bool
    {
        return User::query()->withoutGlobalScope(TenantScope::class)->where('mobile', $mobile)->exists();
    }
}
