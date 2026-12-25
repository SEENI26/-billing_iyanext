<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modules that were always on can now be switched off for a business. Every business,
 * industry and plan that is already here keeps exactly what it has today.
 * An empty catalogue is left to the seeder.
 */
return new class extends Migration
{
    /** Were always on => the group they are in now. */
    private const COMMON = ['products' => 'products', 'stock' => 'stock', 'customers' => 'people', 'suppliers' => 'people', 'purchases' => 'buying', 'sales' => 'selling', 'payments' => 'accounts', 'reports' => 'accounts'];

    private const NEEDS = [
        'categories' => ['products'], 'sales_orders' => ['products', 'customers'], 'payments' => ['customers', 'suppliers'], 'barcode' => ['products'], 'batch_expiry' => ['stock'], 'serial_numbers' => ['stock'],
        'warranty' => ['products'], 'variants' => ['products'], 'flavours' => ['products'], 'pack_units' => ['products'], 'price_tiers' => ['products', 'customers'], 'weighed_sale' => ['products'],
        'thermal_receipts' => ['sales'], 'combos' => ['sales'], 'addons' => ['sales'], 'vehicle_fit' => ['products'], 'part_numbers' => ['products'], 'tech_specs' => ['products'], 'installation' => ['products', 'customers', 'sales_orders'],
    ];

    /** Names the files gave; a name changed in the console since then is kept. */
    private const RENAMED = [
        ['modules', 'installation', 'Installation & Service', 'Installation Management', 'நிறுவல் மேலாண்மை'],
        ['industries', 'solar', 'Solar & Electrical Dealer', 'Solar Retail', 'சோலார் சில்லறை விற்பனை'],
        ['industries', 'custom', 'Other Business', 'Custom Business', 'பிற வணிகம்'],
    ];

    public function up(): void
    {
        Schema::table('modules', fn (Blueprint $table) => $table->boolean('is_built')->default(false)->after('is_active'));
        Schema::table('module_widgets', fn (Blueprint $table) => $table->boolean('is_standard')->default(false));

        if (DB::table('modules')->where('key', 'products')->exists()) {
            DB::transaction($this->upgrade(...));
        }
    }

    private function upgrade(): void
    {
        foreach (self::COMMON as $key => $group) {
            DB::table('modules')->where('key', $key)->update(['is_core' => false, 'group' => $group]);
        }
        // Bare rows, which the seeder completes. They are needed here for what follows.
        foreach (['categories' => ['Categories & Brands', 'வகைகள் & பிராண்டுகள்', 'products'], 'sales_orders' => ['Sales Orders', 'விற்பனை ஆர்டர்கள்', 'selling']] as $key => [$name, $nameTa, $group]) {
            DB::table('modules')->insertOrIgnore(['key' => $key, 'name' => $name, 'name_ta' => $nameTa, 'group' => $group, 'created_at' => now(), 'updated_at' => now()]);
        }
        $ids = DB::table('modules')->pluck('id', 'key');
        DB::table('field_definitions')->where('entity', 'product')->whereIn('key', ['category', 'subcategory', 'brand'])->update(['module_id' => $ids['categories']]);
        DB::table('module_widgets')->whereIn('module_id', $ids->only(array_keys(self::COMMON)))->update(['is_standard' => true]);

        foreach (self::NEEDS as $key => $needs) {
            if ($ids->has($key)) {
                DB::table('module_dependencies')->insertOrIgnore($ids->only($needs)->values()->map(fn ($id) => ['module_id' => $ids[$key], 'depends_on_id' => $id])->all());
            }
        }

        $common = $ids->only([...array_keys(self::COMMON), 'categories'])->values();
        $this->give('industries', 'industry_modules', 'industry_id', $common, ['on_by_default' => true]);
        $this->give('tenants', 'tenant_modules', 'tenant_id', $common, ['enabled' => true, 'set_by' => 'platform', 'created_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('plans')->where('includes_all_modules', false)->pluck('id') as $plan) {
            DB::table('plan_modules')->insertOrIgnore($common->map(fn ($id) => ['plan_id' => $plan, 'module_id' => $id])->all());
        }
        // Whoever has installations gets the orders these need from now on.
        if ($ids->has('installation')) {
            foreach (['industry_modules' => 'industry_id, on_by_default', 'plan_modules' => 'plan_id', 'tenant_modules' => 'tenant_id, enabled, set_by, created_at, updated_at'] as $table => $columns) {
                DB::statement("insert ignore into $table (module_id, $columns) select ?, $columns from $table where module_id = ?", [$ids['sales_orders'], $ids['installation']]);
            }
        }

        foreach (self::RENAMED as [$table, $key, $old, $name, $nameTa]) {
            DB::table($table)->where('key', $key)->where('name', $old)->update(['name' => $name, 'name_ta' => $nameTa]);
        }
        // Everything worked out from the old catalogue is out of date.
        $version = DB::table('platform_settings')->where('key', 'catalogue_version');
        $version->update(['value' => json_encode((int) json_decode($version->value('value') ?? '0') + 1)]);
    }

    private function give(string $owners, string $table, string $column, Collection $modules, array $values): void
    {
        foreach (DB::table($owners)->pluck('id') as $id) {
            DB::table($table)->insertOrIgnore($modules->map(fn ($module) => [$column => $id, 'module_id' => $module] + $values)->all());
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Businesses may have switched these modules off by now, so this cannot be undone. Restore a backup instead.');
    }
};
