<?php

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (self $model): void {
            $model->tenant_id ??= app(TenantContext::class)->id();
        });

        // Eloquent saves and deletes a loaded model by primary key without
        // global scopes, so ownership is checked here as well.
        $guard = function (self $model): void {
            $current = app(TenantContext::class)->id();
            $owner = $model->exists ? $model->getOriginal('tenant_id') : ($model->tenant_id ?? $current);

            if ((int) $owner !== $current || (int) ($model->tenant_id ?? $current) !== $current) {
                throw new CrossTenantWrite($model::class);
            }
        };

        static::saving($guard);
        static::deleting($guard);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
