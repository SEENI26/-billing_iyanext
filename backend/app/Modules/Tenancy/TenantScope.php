<?php

namespace App\Modules\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        // id() throws when no business is set, so a forgotten context fails
        // loudly instead of returning every business's rows.
        $builder->where($model->qualifyColumn('tenant_id'), app(TenantContext::class)->id());
    }
}
