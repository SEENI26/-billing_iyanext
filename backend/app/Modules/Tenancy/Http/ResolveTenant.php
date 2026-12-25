<?php

namespace App\Modules\Tenancy\Http;

use App\Modules\Identity\IdentityLookup;
use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Takes the business from the signed-in person's memberships, and nowhere else. */
class ResolveTenant
{
    public function __construct(private TenantContext $context, private IdentityLookup $identity) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        $tenant = $this->identity->businessesOf($user)->first();

        if (! $tenant) {
            Auth::guard('web')->logoutCurrentDevice();
            throw new AuthenticationException;
        }

        $this->context->set($tenant);
        app()->setLocale($user->language);

        return $next($request);
    }
}
