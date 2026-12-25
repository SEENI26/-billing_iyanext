<?php

namespace App\Modules\Tenancy\Http;

use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantStatus;
use App\Support\ApiProblem;
use Closure;
use Illuminate\Http\Request;

class EnsureTenantActive
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $tenant = $this->context->get();

        if (! $tenant->status->canUseApp()) {
            throw new ApiProblem('tenant_suspended', __('This business account is not active. Please contact support.'), 403);
        }
        if ($tenant->status === TenantStatus::Trial && $tenant->trial_ends_at?->isPast()) {
            throw new ApiProblem('trial_ended', __('Your trial has ended. Your data is safe. Please contact us to continue.'), 403);
        }

        return $next($request);
    }
}
