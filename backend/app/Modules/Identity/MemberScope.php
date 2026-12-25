<?php

namespace App\Modules\Identity;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** A business sees only the people who are in it. With no business in context this throws, as every scope here does. */
class MemberScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = app(TenantContext::class)->id();

        $builder->whereExists(fn ($q) => $q->selectRaw('1')->from('tenant_user_memberships')
            ->whereColumn('tenant_user_memberships.user_id', $model->qualifyColumn('id'))
            ->where('tenant_user_memberships.tenant_id', $tenantId));
    }
}
