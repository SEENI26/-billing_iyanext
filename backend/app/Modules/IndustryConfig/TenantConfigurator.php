<?php

namespace App\Modules\IndustryConfig;

use App\Modules\Audit\AuditLogger;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\Subscription\Models\Subscription;
use App\Modules\Tenancy\TenantContext;
use App\Support\ApiProblem;
use Illuminate\Support\Facades\DB;

/** Changes one business's own configuration. */
class TenantConfigurator
{
    public function __construct(private TenantContext $context, private Catalogue $catalogue, private AuditLogger $audit) {}

    /**
     * Gives the business exactly these modules, besides the ones that are always on. A module
     * taken away is only switched off: its records stay, and come back with it.
     *
     * @param  list<string>  $keys
     * @return array{added: list<string>, removed: list<string>}
     */
    public function assign(array $keys): array
    {
        $modules = $this->catalogue->modules();
        $keys = array_values(array_unique(array_filter($keys, fn ($key) => ! ($modules[$key]['is_core'] ?? false))));
        $this->mustBeAssignable($keys, $modules);

        return DB::transaction(function () use ($keys, $modules) {
            $before = $this->assigned($modules);
            $change = ['added' => array_values(array_diff($keys, $before)), 'removed' => array_values(array_diff($before, $keys))];
            foreach (['added' => true, 'removed' => false] as $which => $enabled) {
                foreach ($change[$which] as $key) {
                    TenantModule::updateOrCreate(['module_id' => $modules[$key]['id']], ['enabled' => $enabled, 'set_by' => 'platform']);
                }
            }
            if ($change['added'] || $change['removed']) {
                $this->audit->record('modules.changed', null, array_filter(['removed' => $change['removed']]), array_filter(['added' => $change['added']]));
                $this->changed();
            }

            return $change;
        });
    }

    /**
     * Adds modules the business has never had, and changes none that it has.
     * One that is not in its plan, or needs something the business lacks, waits switched off.
     *
     * @param  array<string, bool>  $offer  module key => on by default
     * @param  'platform'|'industry'  $by
     */
    public function offer(array $offer, string $by = 'platform'): void
    {
        $modules = $this->catalogue->modules();
        $plan = $this->planModules();
        $known = TenantModule::pluck('module_id')->all();
        $new = array_filter($offer, fn ($key) => ! $modules[$key]['is_core'] && ! in_array($modules[$key]['id'], $known), ARRAY_FILTER_USE_KEY);
        $on = [...$this->assigned($modules), ...array_keys(array_filter($modules, fn ($m) => $m['is_core']))];
        $wanted = array_filter(array_keys(array_filter($new)), fn ($key) => $modules[$key]['is_active'] && ($plan === null || in_array($key, $plan, true)));
        do {
            $ready = array_filter($wanted, fn ($key) => array_diff($modules[$key]['needs'], $on) === []);
            $on = [...$on, ...$ready];
            $wanted = array_diff($wanted, $ready);
        } while ($ready);

        foreach (array_keys($new) as $key) {
            TenantModule::create(['module_id' => $modules[$key]['id'], 'enabled' => in_array($key, $on, true), 'set_by' => $by]);
        }
        $this->changed();
    }

    /** Whether the present list could be assigned again, for a business that is about to open. */
    public function mustBeValid(): void
    {
        $modules = $this->catalogue->modules();
        $this->mustBeAssignable($this->assigned($modules), $modules);
    }

    /** Makes every signed-in screen pick up the new configuration. */
    public function changed(): void
    {
        $this->context->get()->increment('config_version');
    }

    /** @return list<string> */
    private function assigned(array $modules): array
    {
        $ids = TenantModule::where('enabled', true)->pluck('module_id')->all();

        return array_keys(array_filter($modules, fn ($m) => ! $m['is_core'] && in_array($m['id'], $ids)));
    }

    /** @return ?list<string> null when the plan has every module, or there is no plan yet */
    private function planModules(): ?array
    {
        $planId = Subscription::where('is_current', true)->value('plan_id');

        return $planId ? $this->catalogue->planModules($planId) : null;
    }

    /** A module that needs a GSTIN may be given to a business without one: it starts working once there is a GSTIN. */
    private function mustBeAssignable(array $keys, array $modules): void
    {
        $plan = $this->planModules();

        foreach ($keys as $key) {
            if (! ($modules[$key]['is_active'] ?? false)) {
                throw new ApiProblem('module_unknown', __('There is no module called :module that can be used now.', ['module' => isset($modules[$key]) ? $this->name($modules[$key]) : $key]));
            }
            if ($plan !== null && ! in_array($key, $plan, true)) {
                throw new ApiProblem('module_not_in_plan', __(':module is not part of this plan.', ['module' => $this->name($modules[$key])]));
            }
            $missing = array_filter($modules[$key]['needs'], fn ($need) => ! $modules[$need]['is_core'] && ! in_array($need, $keys, true));
            if ($missing !== []) {
                throw new ApiProblem('module_needs', __(':module needs :needs.', ['module' => $this->name($modules[$key]), 'needs' => implode(', ', array_map(fn ($need) => $this->name($modules[$need]), $missing))]));
            }
        }
    }

    private function name(array $module): string
    {
        return app()->getLocale() === 'ta' ? $module['name_ta'] : $module['name'];
    }
}
