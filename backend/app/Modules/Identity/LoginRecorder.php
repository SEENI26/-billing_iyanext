<?php

namespace App\Modules\Identity;

use App\Modules\Audit\Models\LoginEvent;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;

/** Keeps the sign-in history a business can look back on. */
class LoginRecorder
{
    public function __construct(private TenantContext $context) {}

    public function record(User $user, Tenant $tenant, string $outcome, Request $request): void
    {
        $this->context->run($tenant, function () use ($user, $outcome, $request) {
            LoginEvent::create(['user_id' => $user->id, 'outcome' => $outcome, 'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 500)]);
            if ($outcome === 'success') {
                Membership::where('user_id', $user->id)->update(['last_login_at' => now()]);
            }
        });
    }
}
