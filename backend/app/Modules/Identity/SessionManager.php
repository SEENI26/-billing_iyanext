<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Models\Session;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Collection;

class SessionManager
{
    public function for(User $user): Collection
    {
        return Session::where('user_id', $user->id)
            ->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)
            ->orderByDesc('last_activity')->get();
    }

    public function endAll(User $user, ?string $exceptId = null): void
    {
        Session::where('user_id', $user->id)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->delete();
    }
}
