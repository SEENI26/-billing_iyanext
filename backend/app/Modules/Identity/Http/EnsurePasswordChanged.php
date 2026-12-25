<?php

namespace App\Modules\Identity\Http;

use App\Support\ApiProblem;
use Closure;
use Illuminate\Http\Request;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->user()->must_change_password && ! $request->routeIs('auth.me', 'auth.change-password')) {
            throw new ApiProblem('password_change_required', __('Please choose a new password to continue.'), 403);
        }

        return $next($request);
    }
}
