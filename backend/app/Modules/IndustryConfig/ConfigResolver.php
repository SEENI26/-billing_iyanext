<?php

namespace App\Modules\IndustryConfig;

use App\Modules\IndustryConfig\Models\IndustryDocumentLayout;
use App\Modules\IndustryConfig\Models\TenantCustomField;
use App\Modules\IndustryConfig\Models\TenantFieldOverride;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\Subscription\Models\Subscription;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;

class ConfigResolver
{
    public function __construct(private Catalogue $catalogue, private TenantContext $context) {}

    public function for(Tenant $tenant): EffectiveConfig
    {
        $version = $this->catalogue->version().'.'.$tenant->config_version;
        $config = Cache::remember("tenant:{$tenant->id}:config:$version", now()->addDay(),
            fn () => $this->context->run($tenant, fn () => $this->resolve($tenant)));

        return new EffectiveConfig($version, ...$config);
    }

    /** Works out which modules are really on. */
    private function modules(Tenant $tenant): array
    {
        $chosen = TenantModule::where('enabled', true)->pluck('module_id')->all();
        $planId = Subscription::where('is_current', true)->value('plan_id');
        $plan = $planId ? $this->catalogue->planModules($planId) : null;

        $on = array_filter($this->catalogue->modules(), fn ($m) => $m['is_active']
            && ($m['is_core'] || (in_array($m['id'], $chosen) && ($plan === null || in_array($m['key'], $plan, true))))
            && (! $m['requires_gstin'] || $tenant->gst_status !== 'unregistered'));

        // A module whose dependency is not available cannot work either.
        do {
            $before = count($on);
            $on = array_filter($on, fn ($m) => array_diff($m['needs'], array_keys($on)) === []);
        } while (count($on) !== $before);

        return $on;
    }

    private function resolve(Tenant $tenant): array
    {
        $on = $this->modules($tenant);
        $collect = fn (string $part) => array_merge(...(array_values(array_column($on, $part)) ?: [[]]));

        $menu = $collect('menu');
        usort($menu, fn ($a, $b) => $a['sort_order'] <=> $b['sort_order']);

        $custom = TenantCustomField::orderBy('sort_order')->orderBy('id')->get();
        $columns = array_merge($collect('columns'), $custom->where('entity', 'document_line')->where('is_hidden', false)
            ->map(fn ($f) => ['key' => $f->key, 'label' => $f->label, 'label_ta' => $f->label_ta, 'is_numeric' => in_array($f->type, ['number', 'decimal'])])->values()->all());

        return [
            'modules' => array_keys($on),
            'capabilities' => array_values(array_unique($collect('capabilities'))),
            'menu' => $menu,
            'fields' => $this->fields($collect('fields'), $custom),
            'availableColumns' => $columns,
            'documentColumns' => $this->documentColumns($tenant, array_column($columns, 'key')),
            'widgets' => $this->widgets($on),
        ];
    }

    private function fields(array $definitions, $custom): array
    {
        $overrides = TenantFieldOverride::all()->keyBy('field_definition_id');
        $fields = array_fill_keys(FieldEntity::values(), []);

        foreach ($definitions as $f) {
            $o = $overrides->get($f['id']);
            if ($o?->is_hidden && ! $f['is_locked']) {
                continue;
            }
            $f['label'] = $o?->label ?: $f['label'];
            $f['label_ta'] = $o?->label_ta ?: $f['label_ta'];
            $f['is_required'] = $f['is_locked'] ? $f['is_required'] : ($o?->is_required ?? $f['is_required']);
            $f['sort_order'] = $o?->sort_order ?? $f['sort_order'];
            $fields[$f['entity']][] = ['is_custom' => false] + $f;
        }
        foreach ($custom->where('is_hidden', false) as $f) {
            $fields[$f->entity][] = ['is_custom' => true] + $f->only(['id', 'entity', 'key', 'label', 'label_ta', 'type', 'options', 'is_required', 'sort_order'])
                + ['rules' => null, 'unit' => null, 'is_locked' => false, 'is_searchable' => false, 'show_in_list' => false, 'storage' => 'attribute', 'permission' => null];
        }
        foreach ($fields as &$list) {
            usort($list, fn ($a, $b) => $a['sort_order'] <=> $b['sort_order']);
        }

        return $fields;
    }

    private function documentColumns(Tenant $tenant, array $available): array
    {
        $own = TenantSetting::where('group', 'invoice')->first()?->value['columns'] ?? [];
        $layouts = $own + IndustryDocumentLayout::where('industry_id', $tenant->industry_id)->pluck('columns', 'document_type')->all();

        $result = [];
        foreach (DocumentType::cases() as $type) {
            $keys = $layouts[$type->value] ?? $layouts['default'] ?? ['product', 'quantity', 'rate', 'gst', 'amount'];
            // Only a GST-registered business may charge GST on a bill.
            $hidden = $tenant->gst_status === 'registered' && $type->showsTax() ? [] : ['gst'];
            $result[$type->value] = array_values(array_diff(array_intersect($keys, $available), $hidden));
        }

        return $result;
    }

    private function widgets(array $on): array
    {
        $extra = TenantSetting::where('group', 'dashboard')->first()?->value['widgets'] ?? [];
        $widgets = [];
        foreach ($on as $module) {
            foreach ($module['widgets'] as $widget) {
                if ($widget['is_standard'] || in_array($widget['key'], $extra, true)) {
                    $widgets[] = array_diff_key($widget, ['is_standard' => true]);
                }
            }
        }

        return $widgets;
    }
}
