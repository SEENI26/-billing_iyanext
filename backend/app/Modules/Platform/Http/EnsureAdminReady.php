<?php

namespace App\Modules\Platform\Http;

use App\Support\ApiProblem;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureAdminReady
{
    public function handle(Request $request, Closure $next, string $step = 'complete'): mixed
    {
        $admin = $request->user();

        if (! $admin->is_active) {
            Auth::guard('platform')->logoutCurrentDevice();
            throw new AuthenticationException;
        }
        if ($step === 'complete' && app()->isProduction() && ! $admin->totp_confirmed_at) {
            throw new ApiProblem('totp_setup_required', __('Set up your authenticator app to continue.'), 403);
        }

        return $next($request);
    }
}
