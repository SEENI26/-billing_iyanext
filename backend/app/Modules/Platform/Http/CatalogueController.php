<?php

namespace App\Modules\Platform\Http;

use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\DocumentType;
use App\Modules\IndustryConfig\FieldEntity;
use App\Modules\IndustryConfig\Models\Capability;
use App\Modules\IndustryConfig\Models\FieldDefinition;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Module;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Platform\PlatformAudit;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Plans, industries, modules and fields: what the platform offers. */
class CatalogueController
{
    private const FIELD_TYPES = ['text', 'number', 'decimal', 'date', 'boolean', 'select', 'multiselect'];

    public function __construct(private Catalogue $catalogue, private PlatformAudit $audit) {}

    public function plans(): JsonResponse
    {
        return new JsonResponse(['data' => Plan::with('modules')->orderBy('id')->get()->map($this->planPayload(...))]);
    }

    public function savePlan(Request $request, ?Plan $plan = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'trial_days' => ['required', 'integer', 'between:0,365'],
            'user_limit' => ['present', 'nullable', 'integer', 'between:1,100000'], 'includes_all_modules' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
            'modules' => ['present', 'array', 'list'], 'modules.*' => ['string', 'exists:modules,key'],
        ]);
        if (($plan?->is_default && ! $data['is_default']) || ($data['is_default'] && ! $data['is_active'])) {
            throw ValidationException::withMessages(['is_default' => __('There must always be one active default plan. Make another plan the default first.')]);
        }

        return $this->save('plan', $plan ?? new Plan, $data, ['modules'], function (Plan $plan) use ($data) {
            $plan->modules()->sync(Module::whereIn('key', $this->withNeeds($data['modules']))->pluck('id'));
            if ($plan->is_default) {
                Plan::whereKeyNot($plan->id)->update(['is_default' => false]);
            }
        }, $this->planPayload(...));
    }

    public function industries(): JsonResponse
    {
        return new JsonResponse(['data' => Industry::with(['modules', 'documentLayouts', 'dashboardLayout'])->orderBy('sort_order')->orderBy('id')->get()->map($this->industryPayload(...))]);
    }

    public function saveIndustry(Request $request, ?Industry $industry = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'name_ta' => ['required', 'string', 'max:100'],
            'summary' => ['present', 'nullable', 'string', 'max:250'], 'summary_ta' => ['present', 'nullable', 'string', 'max:250'],
            'icon' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'], 'is_active' => ['required', 'boolean'],
            'modules' => ['present', 'array', 'list'], 'modules.*.key' => ['required', 'string', 'distinct', Rule::exists('modules', 'key')->where('is_core', false)], 'modules.*.on_by_default' => ['required', 'boolean'],
            'document_columns' => ['required', 'array:default,'.implode(',', array_column(DocumentType::cases(), 'value'))], 'document_columns.default' => ['required'],
            'document_columns.*' => ['array', 'list', 'min:1', 'max:12'], 'document_columns.*.*' => ['string', 'distinct:strict'],
            'widgets' => ['present', 'array', 'list'], 'widgets.*' => ['string', 'distinct'],
        ]);

        $modules = array_column($data['modules'], 'on_by_default', 'key');
        // What a default module needs must be on as well.
        $modules = array_fill_keys($this->withNeeds(array_keys(array_filter($modules))), true) + $modules
            + array_fill_keys($this->withNeeds(array_keys($modules)), false);

        $all = $this->catalogue->modules();
        $usable = array_filter($all, fn ($m) => $m['is_core'] || isset($modules[$m['key']]));
        $this->mustBeOneOf('document_columns', array_merge(...array_values($data['document_columns'])), $usable, 'columns');
        $this->mustBeOneOf('widgets', $data['widgets'], $usable, 'widgets');
        $data = ['summary' => $data['summary'] ?? '', 'summary_ta' => $data['summary_ta'] ?? ''] + $data;

        return $this->save('industry', $industry ?? new Industry(['sort_order' => 900]), $data, ['modules', 'document_columns', 'widgets'], function (Industry $industry) use ($data, $modules, $all) {
            $industry->modules()->sync(collect($modules)->mapWithKeys(fn ($on, $key) => [$all[$key]['id'] => ['on_by_default' => $on]])->all());
            $industry->documentLayouts()->delete();
            foreach ($data['document_columns'] as $type => $columns) {
                $industry->documentLayouts()->create(['document_type' => $type, 'columns' => $columns]);
            }
            $industry->dashboardLayout()->updateOrCreate([], ['widgets' => $data['widgets']]);
        }, $this->industryPayload(...));
    }

    /** Offers the industry's newer modules to chosen existing businesses. Never switches anything off. */
    public function applyIndustry(Request $request, Industry $industry, TenantConfigurator $configurator): JsonResponse
    {
        $ids = $request->validate(['business_ids' => ['required', 'array', 'list', 'max:500'], 'business_ids.*' => ['integer', 'distinct', Rule::exists('tenants', 'id')->where('industry_id', $industry->id)]])['business_ids'];

        foreach (Tenant::whereIn('id', $ids)->get() as $tenant) {
            $this->audit->onBusiness($tenant, 'industry.update_applied', [], function () use ($industry, $configurator) {
                $has = TenantModule::pluck('module_id')->all();
                foreach ($industry->modules->whereNotIn('id', $has) as $module) {
                    TenantModule::create(['module_id' => $module->id, 'enabled' => (bool) $module->pivot->on_by_default, 'set_by' => 'platform']);
                }
                $configurator->changed();
            });
        }

        return new JsonResponse(null, 204);
    }

    public function modules(): JsonResponse
    {
        return new JsonResponse([
            'data' => array_values($this->catalogue->modules()),
            'capabilities' => Capability::orderBy('key')->get(['key', 'description']),
            'document_types' => array_map(fn (DocumentType $t) => ['key' => $t->value, 'name' => $t->labels()[0]], DocumentType::cases()),
        ]);
    }

    public function saveModule(Request $request, ?Module $module = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'name_ta' => ['required', 'string', 'max:100'],
            'description' => ['present', 'nullable', 'string', 'max:500'], 'description_ta' => ['present', 'nullable', 'string', 'max:500'],
            'group' => ['required', 'string', 'max:40', 'regex:/^[a-z_]+$/'], 'requires_gstin' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
            'capabilities' => ['present', 'array', 'list'], 'capabilities.*' => ['string', 'exists:capabilities,key'],
            'needs' => ['present', 'array', 'list'], 'needs.*' => ['string', 'exists:modules,key'],
        ]);
        if ($module?->is_core && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => __('A core module is always on.')]);
        }
        if ($module && in_array($module->key, $this->withNeeds($data['needs']), true)) {
            throw ValidationException::withMessages(['needs' => __('Two modules cannot need each other.')]);
        }
        $data = ['description' => $data['description'] ?? '', 'description_ta' => $data['description_ta'] ?? ''] + $data;

        return $this->save('module', $module ?? new Module(['sort_order' => 900]), $data, ['capabilities', 'needs'], function (Module $module) use ($data) {
            $module->capabilities()->sync($data['capabilities']);
            $module->dependencies()->sync(Module::whereIn('key', $data['needs'])->pluck('id'));
        }, fn (Module $module) => $this->catalogue->modules()[$module->key]);
    }

    public function storeField(Request $request): JsonResponse
    {
        $data = $request->validate($this->fieldRules() + [
            'module' => ['required', 'string', 'exists:modules,key'], 'entity' => ['required', Rule::in(FieldEntity::values())],
            'type' => ['required', Rule::in(self::FIELD_TYPES)],
        ]);
        $this->mustHaveOptions($data['type'], $data);

        $field = new FieldDefinition(['sort_order' => 900, 'module_id' => Module::where('key', $data['module'])->value('id')]);
        unset($data['module']);

        return $this->save('field', $field, $data, [], null, fn ($f) => $f->withoutRelations()->toArray());
    }

    /** What kind of value a field holds never changes: saved values would stop making sense. */
    public function updateField(Request $request, FieldDefinition $field): JsonResponse
    {
        $data = $request->validate($this->fieldRules());
        $this->mustHaveOptions($field->type, $data);
        if ($field->is_locked && $data['is_required'] !== $field->is_required) {
            throw ValidationException::withMessages(['is_required' => __('This field is always needed, so it cannot be hidden or made optional.')]);
        }

        // A pattern is set in the catalogue files, not in the console, so saving there must keep it.
        $data['rules'] = (($data['rules'] ?? []) + array_intersect_key($field->rules ?? [], ['regex' => 1])) ?: null;

        return $this->save('field', $field, $data, [], null, fn ($f) => $f->toArray());
    }

    private function fieldRules(): array
    {
        return [
            'label' => ['required', 'string', 'max:100'], 'label_ta' => ['required', 'string', 'max:100'],
            'unit' => ['present', 'nullable', 'string', 'max:20'], 'is_required' => ['required', 'boolean'], 'is_searchable' => ['required', 'boolean'], 'show_in_list' => ['required', 'boolean'],
            'options' => ['present', 'nullable', 'array', 'list', 'max:100'], 'options.*.value' => ['required', 'string', 'max:100', 'distinct'], 'options.*.label' => ['required', 'string', 'max:100'], 'options.*.label_ta' => ['required', 'string', 'max:100'],
            'rules' => ['present', 'nullable', 'array:min,max'], 'rules.min' => ['sometimes', 'numeric'], 'rules.max' => ['sometimes', 'numeric'],
            'sort_order' => ['sometimes', 'integer', 'between:0,9999'],
        ];
    }

    private function mustHaveOptions(string $type, array $data): void
    {
        if (in_array($type, ['select', 'multiselect']) !== ! empty($data['options'])) {
            throw ValidationException::withMessages(['options' => __('Choices are needed for a choice field, and only there.')]);
        }
    }

    private function mustBeOneOf(string $input, array $keys, array $modules, string $part): void
    {
        $unknown = array_diff($keys, array_column(array_merge(...array_values(array_column($modules, $part))), 'key'));
        if ($unknown !== []) {
            throw ValidationException::withMessages([$input => __('Not available with these modules: :keys', ['keys' => implode(', ', array_unique($unknown))])]);
        }
    }

    /** @return list<string> the non-core modules given, and all they need */
    private function withNeeds(array $keys): array
    {
        $all = $this->catalogue->modules();
        for ($i = 0; $i < count($keys); $i++) {
            $keys = array_values(array_unique([...$keys, ...array_filter($all[$keys[$i]]['needs'], fn ($n) => ! $all[$n]['is_core'])]));
        }

        return $keys;
    }

    private function save(string $kind, Model $model, array $data, array $relations, ?\Closure $relate, \Closure $payload): JsonResponse
    {
        $new = ! $model->exists;
        DB::transaction(function () use ($kind, $model, $data, $relations, $relate, $new) {
            $before = $new ? [] : array_intersect_key($model->toArray(), $data);
            if ($new) {
                $model->key = $this->newKey($model, $data['name'] ?? $data['label']);
            }
            $model->fill(array_diff_key($data, array_flip($relations)))->save();
            $relate && $relate($model);
            $this->catalogue->touch();
            $this->audit->record($new ? "$kind.created" : "$kind.updated", $model, $before, $data);
        });

        return new JsonResponse(['data' => $payload($model->fresh())], $new ? 201 : 200);
    }

    private function newKey(Model $model, string $name): string
    {
        $base = Str::limit(Str::slug($name, '_') ?: 'item', 45, '');

        return $model->newQuery()->where('key', $base)->exists() ? $base.'_'.Str::lower(Str::random(5)) : $base;
    }

    private function planPayload(Plan $plan): array
    {
        return $plan->only(['id', 'key', 'name', 'trial_days', 'user_limit', 'includes_all_modules', 'is_default', 'is_active']) + ['modules' => $plan->modules->pluck('key')];
    }

    private function industryPayload(Industry $industry): array
    {
        return $industry->only(['id', 'key', 'name', 'name_ta', 'summary', 'summary_ta', 'icon', 'is_active']) + [
            'modules' => $industry->modules->map(fn ($m) => ['key' => $m->key, 'on_by_default' => (bool) $m->pivot->on_by_default]),
            'document_columns' => (object) $industry->documentLayouts->pluck('columns', 'document_type')->all(),
            'widgets' => $industry->dashboardLayout?->widgets ?? [],
        ];
    }
}
