<?php

namespace App\Modules\Platform;

use App\Modules\Audit\AuditLogger;
use App\Modules\Audit\Models\PlatformAuditLog;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlatformAudit
{
    public function __construct(private AuditLogger $tenantLog, private TenantContext $context) {}

    public function record(string $action, ?Model $entity = null, array $before = [], array $after = [], ?Tenant $about = null, ?PlatformAdmin $actor = null): void
    {
        $actor ??= Auth::guard('platform')->user();

        PlatformAuditLog::create(['actor_id' => $actor?->id, 'actor_name' => $actor?->name, 'about_business_id' => $about?->id]
            + AuditLogger::entry($action, $entity, $before, $after));
    }

    /** Runs a change to one business and writes it to the platform's log and the business's own. */
    public function onBusiness(Tenant $tenant, string $action, array $after, \Closure $change): void
    {
        DB::transaction(function () use ($tenant, $action, $after, $change) {
            $before = array_intersect_key($tenant->getAttributes(), $after);
            $this->context->run($tenant, function () use ($tenant, $action, $before, $after, $change) {
                $change();
                $this->tenantLog->record($action, $tenant, $before, $after);
            });
            $this->record($action, $tenant, $before, $after, $tenant);
        });
    }
}
