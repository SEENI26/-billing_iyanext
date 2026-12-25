<?php

namespace App\Modules\Tenancy\Http;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Takes the business from the signed-in user's record, and nowhere else. */
class ResolveTenant
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();

        if (! $user->is_active) {
            Auth::guard('web')->logoutCurrentDevice();
            throw new AuthenticationException;
        }

        $this->context->set(Tenant::findOrFail($user->tenant_id));
        app()->setLocale($user->language);

        return $next($request);
    }
}
