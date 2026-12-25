<?php

namespace App\Modules\IndustryConfig\Http;

use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class RequireCapability
{
    public function __construct(private ConfigResolver $resolver, private TenantContext $context) {}

    public function handle(Request $request, Closure $next, string $capability): mixed
    {
        if (! $this->resolver->for($this->context->get())->has($capability)) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}
