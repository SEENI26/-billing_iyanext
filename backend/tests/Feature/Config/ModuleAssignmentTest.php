<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Module;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Support\ApiProblem;
use Database\Seeders\CatalogueSeeder;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('solar');
    $this->tenant = tenantOf($this->owner);
    $this->actingAs($this->owner);
    $this->problem = function (Closure $change): ?string {
        try {
            $change();
        } catch (ApiProblem $e) {
            return "$e->problemCode: {$e->getMessage()}";
        }

        return null;
    };
    $this->on = fn () => app(ConfigResolver::class)->for($this->tenant->fresh())->modules;
});

it('refuses a module without what it needs, names both and saves nothing', function () {
    $before = ($this->on)();
    expect(($this->problem)(fn () => changeModules($this->tenant, add: ['flavours'], remove: ['products'])))->toStartWith('module_needs: ')->toContain('needs Products');
    expect(($this->problem)(fn () => changeModules($this->tenant, remove: ['sales_orders'])))->toBe('module_needs: Installation Management needs Sales Orders.');
    expect(($this->on)())->toBe($before);
});

it('refuses a module that does not exist, is switched off everywhere or is not in the plan', function () {
    expect(($this->problem)(fn () => asTenant($this->tenant->fresh(), fn () => app(TenantConfigurator::class)->assign(['nonsense']))))->toStartWith('module_unknown')
        ->and(($this->problem)(fn () => changeModules($this->tenant, add: ['e_invoice'])))->toStartWith('module_unknown');
    $basic = Plan::create(['key' => 'basic', 'name' => 'Basic', 'includes_all_modules' => false]);
    $basic->modules()->attach(Module::where('key', 'products')->value('id'));
    subscribe($this->tenant, ['plan_id' => $basic->id]);
    expect(($this->problem)(fn () => changeModules($this->tenant)))->toStartWith('module_not_in_plan');
});

it('closes the API of a module that is taken away, keeps its records and brings them back', function (string $module, array $with, string $url, array $new) {
    $id = $this->postJson("/api/v1/$url", $new)->assertCreated()->json('data.id');
    changeModules($this->tenant, remove: [$module, ...$with]);
    foreach ([['GET', $url], ['GET', "$url/$id"], ['POST', $url], ['PUT', "$url/$id"], ['DELETE', "$url/$id"]] as [$method, $path]) {
        $this->json($method, "/api/v1/$path", $new)->assertForbidden();
    }
    changeModules($this->tenant, add: [$module, ...$with]);
    $this->getJson("/api/v1/$url/$id")->assertOk()->assertJsonPath('data.id', $id);
})->with([
    'suppliers' => ['suppliers', ['purchases', 'payments', 'accounts', 'customer_credit'], 'suppliers', ['name' => 'Panel maker']],
    'customers' => ['customers', ['sales', 'quotations', 'sales_orders', 'payments', 'accounts', 'gst_reports', 'installation', 'site_survey', 'service_management', 'amc', 'project_quotes', 'customer_credit', 'solar_system_builder'], 'customers', ['name' => 'Ravi']],
]);

it('works without categories and brands, and keeps what products had', function () {
    $product = ['name' => 'Panel', 'unit' => 'Nos', 'selling_price' => '100', 'category' => 'Panels', 'brand' => 'Sun'];
    $id = $this->postJson('/api/v1/products', $product)->assertCreated()->json('data.id');
    $brand = $this->getJson('/api/v1/product-lists')->json('data.brands.0.id');
    changeModules($this->tenant, remove: ['categories']);
    $this->getJson('/api/v1/product-lists')->assertOk()->assertJsonPath('data.brands', [])->assertJsonPath('data.categories', []);
    $this->patchJson("/api/v1/product-lists/brands/$brand", ['name' => 'Moon'])->assertForbidden();
    expect($this->putJson("/api/v1/products/$id", ['name' => 'Panel 540'] + $product)->assertOk()->json('data.values'))->not->toHaveKeys(['brand', 'category']);
    changeModules($this->tenant, add: ['categories']);
    $this->getJson("/api/v1/products/$id")->assertJsonPath('data.values.brand', 'Sun')->assertJsonPath('data.values.category', 'Panels');
});

it('lets a module that needs a GSTIN wait for one', function () {
    $tenant = tenantOf(registerBusiness('wholesale', ['gst_status' => 'unregistered', 'gstin' => null]));
    changeModules($tenant);
    $on = fn () => app(ConfigResolver::class)->for($tenant->fresh())->hasModule('gst_reports');
    expect($on())->toBeFalse();
    $tenant->update(['gst_status' => 'registered', 'gstin' => '33AAPFU0939F1Z2']);
    asTenant($tenant, fn () => app(TenantConfigurator::class)->changed());
    expect($on())->toBeTrue();
});

it('writes down what was added and removed, and nothing when nothing changed', function () {
    changeModules($this->tenant, add: ['barcode'], remove: ['project_quotes']);
    changeModules($this->tenant);
    $entry = asTenant($this->tenant, fn () => AuditLog::where('action', 'modules.changed')->sole());
    expect($entry->after)->toBe(['added' => ['barcode']])->and($entry->before)->toBe(['removed' => ['project_quotes']]);
});

it('offers newer modules of an industry without breaking what the business has', function () {
    changeModules($this->tenant, remove: ['amc', 'service_management']);
    asTenant($this->tenant, function () {
        TenantModule::whereIn('module_id', Module::whereIn('key', ['amc', 'barcode'])->pluck('id'))->delete();
        app(TenantConfigurator::class)->offer(['amc' => true, 'barcode' => true, 'service_management' => true, 'eway_bill' => false]);
    });
    // AMC needs service management, which was switched off for this business and stays so.
    expect(($this->on)())->toContain('barcode')->not->toContain('amc', 'service_management');
});

it('gives every industry only sets that fit together', function () {
    $modules = app(Catalogue::class)->modules();
    foreach (Industry::with('modules')->get() as $industry) {
        $on = $industry->modules->where('pivot.on_by_default', true)->pluck('key')->all();
        expect(array_diff(app(Catalogue::class)->withNeeds($on), $on))->toBe([], $industry->key);
    }
    expect($modules['installation']['needs'])->toEqualCanonicalizing(['products', 'customers', 'sales_orders']);
});
