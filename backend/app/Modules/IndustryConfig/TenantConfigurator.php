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

    /** @param  'owner'|'platform'  $by  an owner may use only the modules offered to the business */
    public function setModule(string $key, bool $on, string $by = 'owner'): void
    {
        $modules = $this->catalogue->modules();
        $module = $modules[$key] ?? null;
        $offered = $module && TenantModule::where('module_id', $module['id'])->exists();
        abort_unless($module && $module['is_active'] && ($by === 'platform' || $module['is_core'] || $offered), 404);

        if ($module['is_core']) {
            throw new ApiProblem('module_is_core', __('This module is always on.'));
        }

        DB::transaction(function () use ($module, $modules, $on, $by) {
            $on ? $this->turnOn($module, $modules, $by) : $this->turnOff($module, $modules, $by);
            $this->audit->record($on ? 'module.enabled' : 'module.disabled', null, [], ['module' => $module['key']]);
            $this->changed();
        });
    }

    /** Makes every signed-in screen pick up the new configuration. */
    public function changed(): void
    {
        $this->context->get()->increment('config_version');
    }

    private function turnOn(array $module, array $modules, string $by): void
    {
        $planId = Subscription::where('is_current', true)->value('plan_id');
        $plan = $planId ? $this->catalogue->planModules($planId) : null;

        if (! $module['is_core'] && $plan !== null && ! in_array($module['key'], $plan, true)) {
            throw new ApiProblem('module_not_in_plan', __(':module is not part of your plan.', ['module' => $this->name($module)]));
        }
        if ($module['requires_gstin'] && $this->context->get()->gst_status === 'unregistered') {
            throw new ApiProblem('module_needs_gstin', __(':module needs a GSTIN. Add it in Business settings first.', ['module' => $this->name($module)]));
        }
        foreach ($module['needs'] as $need) {
            if (! $modules[$need]['is_core']) {
                $this->turnOn($modules[$need], $modules, $by);
            }
        }
        TenantModule::updateOrCreate(['module_id' => $module['id']], ['enabled' => true, 'set_by' => $by]);
    }

    private function turnOff(array $module, array $modules, string $by): void
    {
        $enabled = TenantModule::where('enabled', true)->pluck('module_id')->all();
        $users = array_filter($modules, fn ($m) => in_array($m['id'], $enabled) && in_array($module['key'], $m['needs'], true));

        if ($users !== []) {
            throw new ApiProblem('module_in_use', __('Turn off :modules first. It needs :module.', [
                'modules' => implode(', ', array_map($this->name(...), $users)), 'module' => $this->name($module),
            ]));
        }
        TenantModule::updateOrCreate(['module_id' => $module['id']], ['enabled' => false, 'set_by' => $by]);
    }

    private function name(array $module): string
    {
        return app()->getLocale() === 'ta' ? $module['name_ta'] : $module['name'];
    }
}
