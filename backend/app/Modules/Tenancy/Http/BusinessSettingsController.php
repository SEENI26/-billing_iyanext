<?php

namespace App\Modules\Tenancy\Http;

use App\Modules\Audit\AuditLogger;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Tenancy\BusinessProfile;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessSettingsController
{
    private const EDITABLE = [...BusinessProfile::FIELDS, 'support_access_enabled'];

    public function __construct(private TenantContext $context) {}

    public function show(): JsonResponse
    {
        return $this->respond($this->context->get());
    }

    public function update(Request $request, AuditLogger $audit, TenantConfigurator $configurator): JsonResponse
    {
        $tenant = $this->context->get();
        // Checked as a whole, so changing the state alone still checks it against the GSTIN.
        $data = BusinessProfile::validate($request->only(self::EDITABLE) + $tenant->only(self::EDITABLE), ['support_access_enabled' => ['boolean']]);

        // Letting the platform's staff look in is the owner's decision alone.
        if ((bool) $data['support_access_enabled'] !== $tenant->support_access_enabled) {
            abort_unless($request->user()->isOwner(), 403);
        }

        $before = array_intersect_key($tenant->getAttributes(), $data);
        $tenant->update($data);
        $audit->changed('settings.business_updated', $tenant, $before);
        $configurator->changed();

        return $this->respond($tenant);
    }

    private function respond(Tenant $tenant): JsonResponse
    {
        return new JsonResponse(['data' => $tenant->only(self::EDITABLE) + [
            'public_code' => $tenant->public_code, 'business_code' => $tenant->business_code,
            'timezone' => $tenant->timezone, 'currency' => $tenant->currency,
            'industry' => Industry::find($tenant->industry_id)->only(['key', 'name', 'name_ta']),
            'has_logo' => $tenant->logo_path !== null,
            'has_signature' => $tenant->signature_path !== null,
        ]]);
    }
}
