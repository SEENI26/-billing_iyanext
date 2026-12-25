<?php

namespace App\Modules\Identity;

use App\Modules\Access\Models\Role;
use App\Modules\Access\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Creates a business and its owner, whole or not at all. */
class RegistrationService
{
    public function __construct(private TenantContext $context, private SubscriptionService $subscriptions) {}

    public function register(array $data): User
    {
        try {
            return DB::transaction(function () use ($data) {
                $industry = Industry::with('modules')->where('key', $data['industry'])->where('is_active', true)->firstOrFail();
                $plan = Plan::where('is_default', true)->where('is_active', true)->firstOrFail();

                $tenant = Tenant::create([
                    ...array_intersect_key($data, array_flip(['business_name', 'owner_name', 'mobile', 'email', 'address', 'state_id', 'district', 'pin_code', 'gst_status', 'gstin', 'financial_year_start_month', 'language'])),
                    'industry_id' => $industry->id,
                    'status' => TenantStatus::Active, 'activated_at' => now(),
                ]);

                $this->subscriptions->set($tenant, ['plan_id' => $plan->id, 'trial_days' => $plan->trial_days]);
                $this->subscriptions->start($tenant);

                return $this->context->run($tenant, function () use ($data, $industry) {
                    // A copy, so later edits to the industry do not change this business.
                    foreach ($industry->modules as $module) {
                        TenantModule::create(['module_id' => $module->id, 'enabled' => (bool) $module->pivot->on_by_default, 'set_by' => 'industry']);
                    }
                    TenantSetting::create(['group' => 'invoice', 'value' => InvoiceDefaults::make($data, $industry)]);
                    TenantSetting::create(['group' => 'dashboard', 'value' => ['widgets' => $industry->dashboardLayout?->widgets ?? []]]);

                    $owner = User::create(['name' => $data['owner_name'], 'email' => $data['email'], 'mobile' => $data['mobile'], 'password' => $data['password'], 'language' => $data['language']]);
                    $owner->roles()->attach($this->createRoles());

                    return $owner;
                });
            });
        } catch (UniqueConstraintViolationException $e) {
            // Someone else took the email or mobile between the check and the save.
            $field = str_contains($e->getMessage(), 'users_mobile_unique') ? 'mobile' : 'email';
            throw ValidationException::withMessages([$field => __('This is already registered. Please sign in instead.')]);
        }
    }

    private function createRoles(): int
    {
        foreach (RoleTemplates::ALL as $key => [$name, $nameTa, $permissions]) {
            $role = new Role(['key' => $key, 'name' => $name, 'name_ta' => $nameTa, 'permissions' => $permissions]);
            $role->is_owner = $key === 'owner';
            $role->save();
            $ownerId ??= $role->id;
        }

        return $ownerId;
    }
}
