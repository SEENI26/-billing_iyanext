<?php

namespace App\Modules\Access\Http;

use App\Modules\Access\PermissionChecker;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/** Used on routes as permission:products.edit. A module that is off grants nothing. */
class RequirePermission
{
    public function __construct(private PermissionChecker $checker) {}

    public function handle(Request $request, Closure $next, string $key): mixed
    {
        if (! $this->checker->allows($request->user(), $key)) {
            throw new AuthorizationException;
        }

        return $next($request);
    }
}
