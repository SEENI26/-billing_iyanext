<?php

namespace App\Modules\Tenancy\Http;

use App\Modules\Tenancy\BusinessAccess;
use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;

/** On every request, so a suspended or expired business is shut out of the API at once. */
class EnsureTenantActive
{
    public function __construct(private TenantContext $context, private BusinessAccess $access) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if ($problem = $this->access->problem($this->context->get())) {
            throw $problem;
        }

        return $next($request);
    }
}
