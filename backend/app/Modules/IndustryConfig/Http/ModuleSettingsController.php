<?php

namespace App\Modules\IndustryConfig\Http;

use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/** What a business has been given. Only the platform changes it. */
class ModuleSettingsController
{
    private const SHOWN = ['key', 'name', 'name_ta', 'description', 'description_ta', 'group', 'is_core', 'is_built', 'requires_gstin'];

    public function index(Catalogue $catalogue, ConfigResolver $resolver, TenantContext $context): JsonResponse
    {
        $working = $resolver->for($context->get())->modules;
        $given = TenantModule::where('enabled', true)->pluck('module_id')->all();
        $modules = $catalogue->modules();
        $name = fn (string $key) => ['key' => $key, 'name' => $modules[$key]['name'], 'name_ta' => $modules[$key]['name_ta']];

        $list = array_filter($modules, fn ($m) => $m['is_active'] && ($m['is_core'] || in_array($m['id'], $given)));

        return new JsonResponse(['data' => array_values(array_map(fn ($m) => array_intersect_key($m, array_flip(self::SHOWN)) + [
            // A module can be given and still wait, for a GSTIN or for the plan.
            'enabled' => in_array($m['key'], $working, true),
            'needs' => array_map($name, $m['needs']),
            'adds_fields' => array_map(fn ($f) => ['label' => $f['label'], 'label_ta' => $f['label_ta']], $m['fields']),
        ], $list))]);
    }
}
