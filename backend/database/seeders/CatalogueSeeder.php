<?php

namespace Database\Seeders;

use App\Modules\IndustryConfig\CapabilityRegistry;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\Models\Capability;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Module;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loads configuration, never business records. Safe to run on every deploy:
 * it adds what is missing and leaves edits made in the platform console alone.
 */
class CatalogueSeeder extends Seeder
{
    private const ACTIONS = ['view' => ['View', 'பார்க்க'], 'create' => ['Create', 'உருவாக்க'], 'edit' => ['Edit', 'திருத்த'], 'delete' => ['Delete', 'நீக்க'], 'approve' => ['Approve', 'அனுமதிக்க']];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (CapabilityRegistry::ALL as $key => $description) {
                Capability::updateOrCreate(['key' => $key], ['description' => $description]);
            }
            foreach (require database_path('catalogue/states.php') as $code => $state) {
                State::updateOrCreate(['gst_code' => $code], ['name' => $state[0], 'name_ta' => $state[1], 'is_union_territory' => $state[2] ?? false]);
            }
            Plan::firstOrCreate(['key' => 'standard'], ['name' => 'Standard', 'is_default' => true]);

            $new = $this->modules(require database_path('catalogue/modules.php'));
            $this->industries(require database_path('catalogue/industries.php'), $new);
        });

        app(Catalogue::class)->touch();
    }

    /** @return list<string> the modules that were not here before */
    private function modules(array $modules): array
    {
        $new = [];
        foreach (array_keys($modules) as $order => $key) {
            $m = $modules[$key];
            $module = Module::firstOrCreate(['key' => $key], [
                'name' => $m['name'][0], 'name_ta' => $m['name'][1], 'description' => $m['about'][0], 'description_ta' => $m['about'][1],
                'group' => $m['group'], 'is_core' => $m['core'] ?? false, 'is_active' => $m['active'] ?? true, 'requires_gstin' => $m['gstin'] ?? false, 'sort_order' => $order * 10,
            ]);
            // Not edited in the console, so the files decide.
            $module->update(['is_built' => $m['built'] ?? false, 'sort_order' => $order * 10]);
            // An installed module keeps its own row and links; only parts it has never had are added.
            if ($module->wasRecentlyCreated) {
                $new[$key] = $module;
                $module->capabilities()->attach($m['capabilities'] ?? []);
            }

            foreach ($m['permissions'] ?? [] as $action) {
                $module->permissions()->firstOrCreate(['action' => $action], ['label' => self::ACTIONS[$action][0], 'label_ta' => self::ACTIONS[$action][1]]);
            }
            foreach ($m['special'] ?? [] as $action => $label) {
                $module->permissions()->firstOrCreate(['action' => $action], ['label' => $label[0], 'label_ta' => $label[1], 'is_special' => true]);
            }
            foreach ($m['menu'] ?? [] as $screen => [$label, $labelTa, $group, $icon, $permission]) {
                $module->menuEntries()->firstOrCreate(['screen' => $screen], ['label' => $label, 'label_ta' => $labelTa, 'group' => $group, 'icon' => $icon, 'permission' => $permission])->update(['sort_order' => $order * 10]);
            }
            foreach ($m['columns'] ?? [] as $column => $c) {
                $module->columns()->firstOrCreate(['key' => $column], ['label' => $c[0], 'label_ta' => $c[1], 'is_numeric' => $c[2] ?? false]);
            }
            foreach ($m['widgets'] ?? [] as $widget => $x) {
                $module->widgets()->firstOrCreate(['key' => $widget], ['label' => $x[0], 'label_ta' => $x[1], 'permission' => $x[2], 'is_standard' => $m['standard'] ?? false]);
            }
            foreach ($m['fields'] ?? [] as [$entity, $field, $label, $labelTa, $type, $extra]) {
                $module->fields()->firstOrCreate(['entity' => $entity, 'key' => $field], ['label' => $label, 'label_ta' => $labelTa, 'type' => $type] + $extra);
            }
        }
        foreach ($new as $key => $module) {
            $module->dependencies()->attach(Module::whereIn('key', $modules[$key]['needs'] ?? [])->pluck('id'));
        }

        return array_keys($new);
    }

    private function industries(array $catalogue, array $newModules): void
    {
        ['common' => $common, 'industries' => $industries] = $catalogue;
        $modules = Module::where('is_core', false)->with('dependencies')->get()->toBase()->keyBy('key');

        foreach (array_keys($industries) as $order => $key) {
            $i = $industries[$key];
            $industry = Industry::firstOrCreate(['key' => $key], [
                'name' => $i['name'][0], 'name_ta' => $i['name'][1], 'summary' => $i['summary'][0], 'summary_ta' => $i['summary'][1], 'icon' => $i['icon'], 'sort_order' => $order * 10,
            ]);
            $on = $this->withNeeds([...$common['on'], ...$i['on']], $modules);
            $offered = $this->withNeeds([...$on, ...$common['optional'], ...($i['optional'] === '*' ? $modules->keys()->all() : $i['optional'])], $modules);
            // An installed industry keeps its own choices; only modules that did not exist when they were made are added.
            $adding = $industry->wasRecentlyCreated ? $offered : array_intersect($offered, $newModules);
            $industry->modules()->syncWithoutDetaching($modules->only($adding)->mapWithKeys(fn ($m, $k) => [$m->id => ['on_by_default' => in_array($k, $on, true)]])->all());

            if ($industry->wasRecentlyCreated) {
                $industry->documentLayouts()->create(['document_type' => 'default', 'columns' => $i['columns']]);
                $industry->dashboardLayout()->create(['widgets' => $i['widgets']]);
            }
        }
    }

    /** @return list<string> these modules and all they need */
    private function withNeeds(array $keys, Collection $modules): array
    {
        for ($i = 0; $i < count($keys); $i++) {
            $keys = array_values(array_unique([...$keys, ...$modules[$keys[$i]]->dependencies->where('is_core', false)->pluck('key')->all()]));
        }

        return $keys;
    }
}
