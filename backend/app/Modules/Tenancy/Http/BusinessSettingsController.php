<?php

namespace App\Modules\Tenancy\Http;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Http\RegisterRequest;
use App\Modules\Identity\Support\Gstin;
use App\Modules\Identity\Support\IndianMobile;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BusinessSettingsController
{
    private const EDITABLE = ['business_name', 'owner_name', 'mobile', 'email', 'address', 'state_id', 'district', 'pin_code', 'gst_status', 'gstin', 'financial_year_start_month', 'language', 'support_access_enabled'];

    public function __construct(private TenantContext $context) {}

    public function show(): JsonResponse
    {
        return $this->respond($this->context->get());
    }

    public function update(Request $request, AuditLogger $audit, TenantConfigurator $configurator): JsonResponse
    {
        $tenant = $this->context->get();
        // Checked as a whole, so changing the state alone still checks it against the GSTIN.
        $input = $request->only(self::EDITABLE) + $tenant->only(self::EDITABLE);
        $input['mobile'] = IndianMobile::normalise((string) $input['mobile']) ?? $input['mobile'];
        $input['gstin'] = $input['gst_status'] === 'unregistered' || ! $input['gstin'] ? null : Gstin::normalise((string) $input['gstin']);

        $rules = array_intersect_key((new RegisterRequest)->rules(), array_flip(self::EDITABLE)) + ['support_access_enabled' => ['boolean']];
        $data = Validator::make($input, $rules, (new RegisterRequest)->messages())
            ->after(function ($validator) use ($input) {
                if ($input['gstin'] && ! $validator->errors()->hasAny(['gstin', 'state_id'])) {
                    RegisterRequest::checkGstin($validator, $input['gstin'], (int) $input['state_id']);
                }
            })->validate();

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
            'public_code' => $tenant->public_code,
            'industry' => Industry::find($tenant->industry_id)->only(['key', 'name', 'name_ta']),
            'has_logo' => $tenant->logo_path !== null,
            'has_signature' => $tenant->signature_path !== null,
        ]]);
    }
}
