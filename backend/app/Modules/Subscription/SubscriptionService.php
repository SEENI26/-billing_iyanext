<?php

namespace App\Modules\Subscription;

use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\Models\SubscriptionLimit;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Support\Today;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    public function __construct(private TenantContext $context) {}

    public function current(Tenant $tenant): ?Subscription
    {
        return $this->context->run($tenant, fn () => Subscription::with('limits')->where('is_current', true)->first());
    }

    /**
     * Changes the current subscription, or makes the first one. What is not given stays as it is.
     *
     * @param  array{plan_id?: int, starts_on?: ?string, trial_days?: int, ends_on?: ?string, limits?: array<string, ?int>}  $data
     */
    public function set(Tenant $tenant, array $data): Subscription
    {
        return $this->write($tenant, fn () => $this->fill(Subscription::where('is_current', true)->lockForUpdate()->first() ?? new Subscription(['is_current' => true]), $data));
    }

    /** A new period after the present one, which stays as history. Limits carry over unless given. */
    public function renew(Tenant $tenant, array $data): Subscription
    {
        return $this->write($tenant, function () use ($data) {
            $old = Subscription::with('limits')->where('is_current', true)->lockForUpdate()->firstOrFail();
            $old->update(['is_current' => null]);
            $samePlan = ($data['plan_id'] ?? $old->plan_id) === $old->plan_id;

            return $this->fill(new Subscription(['is_current' => true]), [
                'plan_id' => $data['plan_id'] ?? $old->plan_id,
                'limits' => ($data['limits'] ?? []) + ($samePlan ? $old->limits->pluck('value', 'key')->all() : []),
            ] + $data);
        });
    }

    /** The first day of use, unless one was chosen. */
    public function start(Tenant $tenant): void
    {
        $this->context->run($tenant, function () use ($tenant) {
            if ($this->current($tenant)?->starts_on === null) {
                $this->set($tenant, ['starts_on' => Today::date()]);
            }
        });
    }

    private function write(Tenant $tenant, \Closure $work): Subscription
    {
        return $this->context->run($tenant, fn () => DB::transaction(function () use ($tenant, $work) {
            $subscription = $work();
            // The plan decides which modules may be on.
            $tenant->increment('config_version');

            return $subscription->load('limits');
        }));
    }

    private function fill(Subscription $subscription, array $data): Subscription
    {
        $newPlan = isset($data['plan_id']) && $data['plan_id'] !== $subscription->plan_id ? Plan::findOrFail($data['plan_id']) : null;
        $subscription->fill($data);
        $subscription->trial_ends_on = $subscription->starts_on && $subscription->trial_days > 0
            ? Carbon::parse($subscription->starts_on)->addDays($subscription->trial_days)->toDateString() : null;
        $subscription->save();

        foreach (Limit::cases() as $limit) {
            $given = array_key_exists($limit->value, $data['limits'] ?? []);
            if ($given || $newPlan) {
                SubscriptionLimit::updateOrCreate(['subscription_id' => $subscription->id, 'key' => $limit->value], ['value' => $given ? $data['limits'][$limit->value] : $newPlan->{$limit->planColumn()}]);
            }
        }

        return $subscription;
    }
}
