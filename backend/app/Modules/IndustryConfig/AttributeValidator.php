<?php

namespace App\Modules\IndustryConfig;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Checks an entity's values against the fields this business has. Used by every write from Phase 2 on. */
class AttributeValidator
{
    public function __construct(private ConfigResolver $resolver, private TenantContext $context) {}

    /**
     * @param  list<array<string, mixed>>|null  $fields  the fields to check, or null for all the business has
     * @param  array<string, list<mixed>>  $extra  further rules by field key
     * @return array<string, mixed> only known fields; unknown keys are dropped
     */
    public function validate(string $entity, array $values, ?array $fields = null, array $extra = [], array $messages = []): array
    {
        $fields ??= $this->resolver->for($this->context->get())->fields[$entity] ?? [];
        $label = app()->getLocale() === 'ta' ? 'label_ta' : 'label';

        $rules = [];
        foreach ($fields as $field) {
            $rules[$field['key']] = [...$this->rules($field), ...$extra[$field['key']] ?? []];
            if ($field['type'] === 'multiselect') {
                $rules[$field['key'].'.*'] = [Rule::in(array_column($field['options'] ?? [], 'value'))];
            }
        }

        $valid = Validator::make($values, $rules, $messages, array_column($fields, $label, 'key'))->validate();
        foreach ($fields as $field) {
            if (isset($valid[$field['key']])) {
                $valid[$field['key']] = $this->plain($field['type'], $valid[$field['key']]);
            }
        }

        return $valid;
    }

    /** One way of keeping each type, however it was sent. */
    private function plain(string $type, mixed $value): mixed
    {
        return match ($type) {
            'decimal' => (string) $value,
            'number' => (int) $value,
            'boolean' => (bool) $value,
            default => $value,
        };
    }

    private function rules(array $field): array
    {
        $limits = $field['rules'] ?? [];
        $rules = [$field['is_required'] ? 'required' : 'nullable', ...match ($field['type']) {
            'text' => ['string', 'max:500'],
            'number' => ['integer'],
            // The columns hold ten digits before the point.
            'decimal' => ['numeric', 'decimal:0,4', 'between:-9999999999,9999999999'],
            'date' => ['date_format:Y-m-d'],
            'boolean' => ['boolean'],
            'select' => [Rule::in(array_column($field['options'] ?? [], 'value'))],
            'multiselect' => ['array', 'list'],
        }];

        foreach (['min', 'max'] as $limit) {
            if (isset($limits[$limit])) {
                $rules[] = "$limit:{$limits[$limit]}";
            }
        }
        if (isset($limits['regex'])) {
            $rules[] = 'regex:~'.str_replace('~', '\~', $limits['regex']).'~u';
        }

        return $rules;
    }
}
