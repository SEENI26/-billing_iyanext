<?php

namespace App\Modules\IndustryConfig;

use App\Modules\IndustryConfig\Models\Module;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;

/** Every module with everything it brings, as plain arrays, cached until it changes. */
class Catalogue
{
    private const VERSION = 'catalogue_version';

    public function version(): int
    {
        return (int) (PlatformSetting::find(self::VERSION)?->value ?? 0);
    }

    /** Call after any change to modules, fields, industries or plans. */
    public function touch(): void
    {
        PlatformSetting::updateOrCreate(['key' => self::VERSION], ['value' => $this->version() + 1, 'updated_at' => now()]);
    }

    /** @return array<string, array<string, mixed>> by module key, in display order */
    public function modules(): array
    {
        return Cache::rememberForever('catalogue:'.$this->version(), fn () => Module::query()
            ->with(['capabilities', 'dependencies', 'permissions', 'menuEntries', 'columns', 'widgets', 'fields'])
            ->orderBy('sort_order')->orderBy('id')->get()
            ->mapWithKeys(fn (Module $m) => [$m->key => $m->only(['id', 'key', 'name', 'name_ta', 'description', 'description_ta', 'group', 'is_core', 'is_active', 'is_built', 'requires_gstin']) + [
                'capabilities' => $m->capabilities->pluck('key')->all(),
                'needs' => $m->dependencies->pluck('key')->all(),
                'permissions' => $m->permissions->map(fn ($p) => ['key' => "{$m->key}.{$p->action}"] + $p->only(['action', 'label', 'label_ta', 'is_special']))->all(),
                'menu' => $m->menuEntries->map->only(['screen', 'label', 'label_ta', 'group', 'icon', 'permission', 'sort_order'])->all(),
                'columns' => $m->columns->map->only(['key', 'label', 'label_ta', 'is_numeric'])->all(),
                'widgets' => $m->widgets->map->only(['key', 'label', 'label_ta', 'permission', 'is_standard'])->all(),
                'fields' => $m->fields->map->only(['id', 'entity', 'key', 'label', 'label_ta', 'type', 'options', 'rules', 'unit', 'is_required', 'is_locked', 'is_searchable', 'show_in_list', 'storage', 'permission', 'sort_order'])->all(),
            ]])->all());
    }

    /** @return list<string>|null module keys the plan allows, or null for all */
    public function planModules(int $planId): ?array
    {
        $allowed = Cache::rememberForever("catalogue:{$this->version()}:plan:$planId", function () use ($planId) {
            $plan = Plan::with('modules')->findOrFail($planId);

            return $plan->includes_all_modules ? '*' : $plan->modules->pluck('key')->all();
        });

        return $allowed === '*' ? null : $allowed;
    }

    /**
     * These modules and all they need, without the ones that are always on.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function withNeeds(array $keys): array
    {
        $all = $this->modules();
        for ($i = 0; $i < count($keys); $i++) {
            $keys = array_values(array_unique([...$keys, ...array_filter($all[$keys[$i]]['needs'], fn ($n) => ! $all[$n]['is_core'])]));
        }

        return $keys;
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        return array_merge(...array_map(fn ($m) => array_column($m['permissions'], 'key'), array_values($this->modules())) ?: [[]]);
    }
}
