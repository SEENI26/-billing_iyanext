<?php

namespace App\Modules\IndustryConfig\Http;

use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModuleSettingsController
{
    public function index(Catalogue $catalogue, ConfigResolver $resolver, TenantContext $context): JsonResponse
    {
        $on = $resolver->for($context->get())->modules;
        $offered = TenantModule::pluck('module_id')->all();
        $modules = $catalogue->modules();
        $name = fn (string $key) => ['key' => $key, 'name' => $modules[$key]['name'], 'name_ta' => $modules[$key]['name_ta']];

        $list = array_filter($modules, fn ($m) => $m['is_active'] && ($m['is_core'] || in_array($m['id'], $offered)));

        return new JsonResponse(['data' => array_values(array_map(fn ($m) => array_intersect_key($m, array_flip(['key', 'name', 'name_ta', 'description', 'description_ta', 'group', 'is_core', 'requires_gstin'])) + [
            'enabled' => in_array($m['key'], $on, true),
            'needs' => array_map($name, $m['needs']),
            'adds_fields' => array_map(fn ($f) => ['label' => $f['label'], 'label_ta' => $f['label_ta']], $m['fields']),
        ], $list))]);
    }

    public function update(Request $request, string $module, TenantConfigurator $configurator): JsonResponse
    {
        $configurator->setModule($module, $request->validate(['enabled' => ['required', 'boolean']])['enabled']);

        return new JsonResponse(null, 204);
    }
}
