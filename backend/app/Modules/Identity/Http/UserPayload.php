<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Models\User;

class UserPayload
{
    public static function for(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'language' => $user->language,
            'must_change_password' => $user->must_change_password,
            'email_verified' => $user->email === null || $user->hasVerifiedEmail(),
        ];
    }
}
