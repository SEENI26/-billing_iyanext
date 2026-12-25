<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Collection;

class UserPayload
{
    /** @param  Collection<int, Tenant>  $businesses  every business the person works in */
    public static function for(User $user, Collection $businesses, ?Tenant $current): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'login_id' => $user->login_id,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'language' => $user->language,
            'must_change_password' => $user->must_change_password,
            'email_verified' => $user->email === null || $user->hasVerifiedEmail(),
            'business' => $current?->only(['public_code', 'business_name']),
            'must_choose_business' => $current === null,
            'can_switch_business' => $businesses->count() > 1,
        ];
    }
}
