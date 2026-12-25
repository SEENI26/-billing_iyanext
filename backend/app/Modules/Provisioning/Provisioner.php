<?php

namespace App\Modules\Provisioning;

use App\Modules\Identity\InvitationService;
use App\Modules\Identity\InvoiceDefaults;
use App\Modules\Identity\Models\Invitation;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Support\ApiProblem;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Sets a business up, one part at a time. The console and public sign-up both go through here. */
class Provisioner
{
    public function __construct(private TenantContext $context, private TenantConfigurator $configurator, private SubscriptionService $subscriptions, private InvitationService $invitations) {}

    /** @param  'platform'|'sign_up'  $via */
    public function createDraft(array $profile, string $via): Tenant
    {
        return $this->withOwnCode(fn () => Tenant::create(array_filter($profile, fn ($v) => $v !== null) + ['created_via' => $via]));
    }

    public function updateProfile(Tenant $tenant, array $profile): void
    {
        if ($tenant->activated_at && ($profile['currency'] ?? $tenant->currency) !== $tenant->currency) {
            throw new ApiProblem('currency_fixed', __('The currency cannot change once the business has been activated, because its amounts are kept in it.'));
        }
        $this->withOwnCode(fn () => $tenant->update($profile));
        $this->context->run($tenant, fn () => $this->configurator->changed());
    }

    /**
     * Before activation the business starts afresh from the industry's modules. Afterwards it
     * keeps the ones it has, and what the new industry adds waits switched off. Either way it is
     * a copy, so later changes to the industry do not reach it, nor its own changes the industry.
     */
    public function chooseIndustry(Tenant $tenant, Industry $industry, array $invoice = []): void
    {
        $this->inside($tenant, function () use ($tenant, $industry, $invoice) {
            $fresh = $tenant->activated_at === null;
            if ($fresh) {
                TenantModule::query()->delete();
            }
            $tenant->update(['industry_id' => $industry->id]);
            $this->configurator->offer($industry->modules->mapWithKeys(fn ($m) => [$m->key => $fresh && $m->pivot->on_by_default])->all(), 'industry');

            $settings = TenantSetting::firstOrNew(['group' => 'invoice']);
            $defaults = InvoiceDefaults::make($invoice, $industry);
            $settings->fill(['value' => ['columns' => $defaults['columns']] + ($settings->value ?? $defaults)])->save();
            TenantSetting::updateOrCreate(['group' => 'dashboard'], ['value' => ['widgets' => $industry->dashboardLayout?->widgets ?? []]]);
        });
    }

    /** @return array{added: list<string>, removed: list<string>} */
    public function assignModules(Tenant $tenant, array $keys): array
    {
        return $this->inside($tenant, fn () => $this->configurator->assign($keys));
    }

    public function setOwner(Tenant $tenant, array $data): Invitation
    {
        if ($tenant->activated_at) {
            throw new ApiProblem('already_activated', __('This business has been activated, so its owner is now among its users.'));
        }

        return $this->inside($tenant, fn () => $this->invitations->prepareOwner($data));
    }

    /** What is not given stays as it is. A first subscription takes the rest from its plan. */
    public function setSubscription(Tenant $tenant, array $data): Subscription
    {
        if (! $this->subscriptions->current($tenant)) {
            $data += ['trial_days' => Plan::findOrFail($data['plan_id'])->trial_days];
        }

        return $this->subscriptions->set($tenant, $data);
    }

    private function inside(Tenant $tenant, Closure $work): mixed
    {
        return $this->context->run($tenant, fn () => DB::transaction($work));
    }

    /** Two people may give the same code at the same moment. */
    private function withOwnCode(Closure $save): mixed
    {
        try {
            return DB::transaction($save);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['business_code' => __('Another business has this code.')]);
        }
    }
}
