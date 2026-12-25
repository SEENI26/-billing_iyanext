<?php

namespace App\Modules\Platform\Http;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Models\PlatformAuditLog;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlatformAuditController
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['source' => ['sometimes', Rule::in(['platform', 'business'])], 'action' => ['sometimes', 'string', 'max:80'], 'business_id' => ['sometimes', 'integer'], 'from' => ['sometimes', 'date'], 'to' => ['sometimes', 'date']]);
        $ofBusinesses = ($f['source'] ?? 'platform') === 'business';
        $column = $ofBusinesses ? 'tenant_id' : 'about_business_id';

        $page = ($ofBusinesses ? AuditLog::withoutGlobalScope(TenantScope::class) : PlatformAuditLog::query())
            ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($f['business_id'] ?? null, fn ($q, $v) => $q->where($column, $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', date('Y-m-d', strtotime("$v +1 day"))))
            ->latest('id')->paginate(50);
        $names = Tenant::whereIn('id', $page->pluck($column))->pluck('business_name', 'id');

        // For a business's own actions, only what kind and when: the details are the business's.
        $shown = $ofBusinesses ? ['id', 'actor_type', 'action', 'created_at'] : ['id', 'actor_name', 'action', 'entity_type', 'entity_id', 'before', 'after', 'ip_address', 'created_at'];

        return new JsonResponse([
            'data' => $page->getCollection()->map(fn ($row) => $row->only($shown) + ['business' => $names[$row->$column] ?? null]),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
