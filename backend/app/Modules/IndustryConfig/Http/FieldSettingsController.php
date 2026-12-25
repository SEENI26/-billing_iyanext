<?php

namespace App\Modules\IndustryConfig\Http;

use App\Modules\Audit\AuditLogger;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\FieldEntity;
use App\Modules\IndustryConfig\Models\TenantCustomField;
use App\Modules\IndustryConfig\Models\TenantFieldOverride;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Tenancy\TenantContext;
use App\Support\ApiProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FieldSettingsController
{
    private const MAX_CUSTOM = 40;

    public function __construct(private Catalogue $catalogue, private ConfigResolver $resolver, private TenantContext $context, private TenantConfigurator $configurator, private AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        $overrides = TenantFieldOverride::all()->keyBy('field_definition_id');
        $fields = array_map(function (array $f) use ($overrides) {
            $o = $overrides->get($f['id']);

            return array_intersect_key($f, array_flip(['id', 'entity', 'key', 'type', 'unit', 'is_locked', 'sort_order'])) + [
                'is_custom' => false,
                'label' => $o?->label ?: $f['label'], 'label_ta' => $o?->label_ta ?: $f['label_ta'],
                'default_label' => $f['label'], 'default_label_ta' => $f['label_ta'],
                'is_hidden' => (bool) $o?->is_hidden, 'is_required' => $o?->is_required ?? $f['is_required'],
            ];
        }, $this->definitions());
        $custom = TenantCustomField::orderBy('id')->get()->map(fn ($f) => ['is_custom' => true, 'is_locked' => false, 'unit' => null, 'default_label' => $f->label, 'default_label_ta' => $f->label_ta]
            + $f->only(['id', 'entity', 'key', 'type', 'options', 'label', 'label_ta', 'is_hidden', 'is_required', 'sort_order']))->all();

        return new JsonResponse(['data' => collect([...$fields, ...$custom])->sortBy('sort_order')->values()]);
    }

    /** Hides, renames or requires one of the built-in fields. */
    public function update(Request $request, int $field): JsonResponse
    {
        $definition = collect($this->definitions())->firstWhere('id', $field);
        abort_unless($definition !== null, 404);
        $data = $request->validate(['is_hidden' => ['sometimes', 'boolean'], 'is_required' => ['sometimes', 'boolean'], 'label' => ['sometimes', 'nullable', 'string', 'max:100'], 'label_ta' => ['sometimes', 'nullable', 'string', 'max:100'], 'sort_order' => ['sometimes', 'integer', 'between:0,9999']]);

        if ($definition['is_locked'] && (($data['is_hidden'] ?? false) || ($data['is_required'] ?? true) === false)) {
            throw new ApiProblem('field_is_locked', __('This field is always needed, so it cannot be hidden or made optional.'));
        }
        TenantFieldOverride::updateOrCreate(['field_definition_id' => $field], $data);
        $this->audit->record('field.updated', null, [], ['field' => $definition['key']] + $data);
        $this->configurator->changed();

        return new JsonResponse(null, 204);
    }

    public function storeCustom(Request $request): JsonResponse
    {
        $data = $request->validate(['entity' => ['required', Rule::in(FieldEntity::values())], 'type' => ['required', Rule::in(['text', 'number', 'decimal', 'date', 'boolean', 'select', 'multiselect'])]] + $this->customRules(required: true));

        if (TenantCustomField::count() >= self::MAX_CUSTOM) {
            throw new ApiProblem('too_many_fields', __('You can add up to :max fields of your own.', ['max' => self::MAX_CUSTOM]));
        }
        // The key is ours, not typed, so it can never clash with a built-in field.
        $field = TenantCustomField::create(['key' => 'custom_'.Str::lower(Str::random(10)), 'label_ta' => $data['label_ta'] ?? $data['label'], 'options' => $this->options($data)] + $data);
        $this->audit->record('field.created', $field, [], ['label' => $field->label, 'entity' => $field->entity]);
        $this->configurator->changed();

        return new JsonResponse(['data' => $field->makeHidden('tenant_id')], 201);
    }

    public function updateCustom(Request $request, TenantCustomField $customField): JsonResponse
    {
        $data = $request->validate($this->customRules(required: false) + ['is_hidden' => ['sometimes', 'boolean']]);
        if (isset($data['options'])) {
            $data['options'] = $this->options(['type' => $customField->type] + $data);
        }
        $before = $customField->getAttributes();
        $customField->update($data);
        $this->audit->changed('field.updated', $customField, $before);
        $this->configurator->changed();

        return new JsonResponse(['data' => $customField->makeHidden('tenant_id')]);
    }

    private function customRules(bool $required): array
    {
        return [
            'label' => [$required ? 'required' : 'sometimes', 'string', 'max:100'],
            'label_ta' => ['sometimes', 'nullable', 'string', 'max:100'],
            'is_required' => ['sometimes', 'boolean'],
            'options' => [$required ? 'required_if:type,select,multiselect' : 'sometimes', 'array', 'list', 'max:100'],
            'options.*' => ['string', 'max:100', 'distinct'],
        ];
    }

    private function options(array $data): ?array
    {
        return in_array($data['type'], ['select', 'multiselect']) ? array_map(fn ($o) => ['value' => $o, 'label' => $o, 'label_ta' => $o], $data['options']) : null;
    }

    private function definitions(): array
    {
        $on = array_flip($this->resolver->for($this->context->get())->modules);

        return array_merge(...array_values(array_column(array_intersect_key($this->catalogue->modules(), $on), 'fields')));
    }
}
