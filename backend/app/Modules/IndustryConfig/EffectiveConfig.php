<?php

namespace App\Modules\IndustryConfig;

/** What one business has, after its modules, plan and own choices are applied. */
final readonly class EffectiveConfig
{
    /**
     * @param  list<string>  $modules
     * @param  list<string>  $capabilities
     * @param  array<string, list<array<string, mixed>>>  $fields  by entity
     * @param  array<string, list<string>>  $documentColumns  column keys by document type
     */
    public function __construct(
        public string $version,
        public array $modules,
        public array $capabilities,
        public array $menu,
        public array $fields,
        public array $availableColumns,
        public array $documentColumns,
        public array $widgets,
    ) {}

    public function has(string $capability): bool
    {
        return in_array($capability, $this->capabilities, true);
    }

    public function hasModule(string $module): bool
    {
        return in_array($module, $this->modules, true);
    }

    /** @param  list<string>  $permissions  what the signed-in person may do */
    public function forPermissions(array $permissions): array
    {
        $allowed = fn (array $item) => ($item['permission'] ?? null) === null || in_array($item['permission'], $permissions, true);
        $columns = array_column($this->availableColumns, null, 'key');

        return [
            'version' => $this->version,
            'modules' => $this->modules,
            'capabilities' => $this->capabilities,
            'menu' => array_values(array_filter($this->menu, $allowed)),
            'fields' => array_map(fn ($fields) => array_values(array_filter($fields, fn ($f) => $allowed($f) && ! EntityFields::waits($f))), $this->fields),
            'document_columns' => array_map(fn ($keys) => array_map(fn ($k) => $columns[$k], $keys), $this->documentColumns),
            'document_types' => array_map(fn (DocumentType $t) => ['key' => $t->value, 'label' => $t->labels()[0], 'label_ta' => $t->labels()[1]], DocumentType::cases()),
            'widgets' => array_values(array_filter($this->widgets, $allowed)),
            'permissions' => $permissions,
        ];
    }
}
