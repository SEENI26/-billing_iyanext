<?php

namespace App\Modules\Identity;

use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\Platform\PlatformSettings;
use App\Modules\Provisioning\Lifecycle;
use App\Modules\Provisioning\Provisioner;
use App\Modules\Tenancy\BusinessProfile;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantStatus;
use App\Support\ApiProblem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A business asks to join. It waits, complete but shut, until the platform's staff activate it. */
class RegistrationService
{
    public function __construct(private Provisioner $provisioner, private Lifecycle $lifecycle, private PlatformSettings $settings) {}

    public function request(array $data): Tenant
    {
        if (! $this->settings->get('sign_up_open')) {
            throw new ApiProblem('sign_up_closed', __('New businesses cannot register here at the moment. Please contact us.'), 403);
        }
        if (Tenant::where('email', $data['email'])->where('created_via', 'sign_up')->where('status', TenantStatus::Pending)->exists()) {
            throw ValidationException::withMessages(['email' => __('We already have a request with this email. We will email you when it is ready.')]);
        }

        return DB::transaction(function () use ($data) {
            $industry = Industry::where('key', $data['industry'])->where('is_active', true)->firstOrFail();
            $plan = Plan::where('is_default', true)->where('is_active', true)->firstOrFail();

            $tenant = $this->provisioner->createDraft(array_intersect_key($data, array_flip(BusinessProfile::FIELDS)), 'sign_up');
            // The plan first: it decides which of the industry's modules are switched on.
            $this->provisioner->setSubscription($tenant, ['plan_id' => $plan->id]);
            $this->provisioner->chooseIndustry($tenant, $industry, $data);
            $this->provisioner->setOwner($tenant, ['name' => $data['owner_name'], 'email' => $data['email'], 'mobile' => $data['mobile'], 'language' => $data['language']]);
            $this->lifecycle->submit($tenant);

            return $tenant;
        });
    }
}
