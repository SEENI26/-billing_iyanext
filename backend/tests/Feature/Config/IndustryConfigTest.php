<?php

use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\DocumentType;
use App\Modules\IndustryConfig\Models\FieldDefinition;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Module;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Symfony\Component\Finder\Finder;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->config = fn (string $industry, array $o = []) => app(ConfigResolver::class)->for(Tenant::find(registerBusiness($industry, $o)->tenant_id));
    $this->labels = fn ($config, string $type = 'tax_invoice') => array_column($config->forPermissions([])['document_columns'][$type], 'label');
    $this->keys = fn ($config, string $entity = 'product') => array_column($config->fields[$entity], 'key');
});

it('gives each industry the bill columns it was specified with', function (string $industry, array $columns) {
    expect(($this->labels)(($this->config)($industry)))->toBe($columns);
})->with([
    ['solar', ['Product', 'Model', 'Capacity', 'Serial Number', 'Quantity', 'Rate', 'GST', 'Amount']],
    ['grocery', ['Product', 'Barcode', 'Quantity', 'MRP', 'Discount', 'GST', 'Amount']],
    ['bike_spares', ['Part Number', 'Brand', 'Compatible Vehicle', 'Quantity', 'Rate', 'GST', 'Amount']],
]);

it('gives each industry its own fields and nothing irrelevant', function () {
    $ice = ($this->keys)(($this->config)('ice_cream'));
    expect($ice)->toContain('flavour', 'serving_size')->not->toContain('track_serials', 'part_number', 'wattage');

    $stationery = ($this->keys)(($this->config)('stationery'));
    expect($stationery)->toContain('pack_unit', 'wholesale_price', 'barcode')->not->toContain('flavour', 'vehicle_model');

    $solar = ($this->config)('solar');
    expect(($this->keys)($solar))->toContain('wattage', 'track_serials', 'warranty_months')->and($solar->has('project_quotes'))->toBeTrue()->and($solar->has('pos_counter'))->toBeFalse();
});

it('resolves every seeded industry, in English and Tamil', function () {
    expect(Industry::count())->toBe(16);
    foreach (Industry::pluck('key') as $key) {
        $config = ($this->config)($key)->forPermissions(app(Catalogue::class)->permissionKeys());
        $labelled = [...$config['menu'], ...array_merge(...array_values($config['fields'])), ...$config['document_columns']['tax_invoice'], ...$config['widgets']];
        foreach ($labelled as $item) {
            expect($item['label'])->not->toBeEmpty()->and($item['label_ta'])->not->toBeEmpty();
        }
    }
    expect(Industry::where('name_ta', '')->count() + Module::where('name_ta', '')->count())->toBe(0);
});

it('charges GST only on a registered business\'s tax documents', function () {
    $registered = ($this->config)('grocery');
    expect(($this->labels)($registered, DocumentType::BillOfSupply->value))->not->toContain('GST');
    expect(($this->labels)(($this->config)('grocery', ['gst_status' => 'unregistered', 'gstin' => null])))->not->toContain('GST');
});

it('offers E-Way Bills only with a GSTIN', function () {
    expect(($this->config)('wholesale')->hasModule('eway_bill'))->toBeTrue();
    expect(($this->config)('wholesale', ['gst_status' => 'unregistered', 'gstin' => null])->hasModule('eway_bill'))->toBeFalse();
});

it('drops a module the plan leaves out, and one switched off for everyone', function () {
    $tenant = Tenant::find(registerBusiness('solar')->tenant_id);
    $resolver = app(ConfigResolver::class);
    expect($resolver->for($tenant)->hasModule('warranty'))->toBeTrue();

    Module::where('key', 'warranty')->update(['is_active' => false]);
    app(Catalogue::class)->touch();
    expect($resolver->for($tenant)->hasModule('warranty'))->toBeFalse();

    $basic = Plan::create(['key' => 'basic', 'name' => 'Basic', 'includes_all_modules' => false]);
    $basic->modules()->attach(Module::where('key', 'tech_specs')->value('id'));
    $tenant->update(['plan_id' => $basic->id, 'config_version' => 2]);
    expect($resolver->for($tenant)->modules)->toContain('tech_specs', 'sales')->not->toContain('installation');
});

it('keeps platform edits when the catalogue is loaded again', function () {
    Industry::where('key', 'solar')->update(['name' => 'Solar Dealers']);
    $this->seed(CatalogueSeeder::class);
    expect(Industry::where('key', 'solar')->value('name'))->toBe('Solar Dealers')->and(Industry::count())->toBe(16);
});

it('adds a new field to a module that is already installed and keeps console edits', function () {
    FieldDefinition::where('key', 'state_code')->delete();
    FieldDefinition::where('key', 'brand')->update(['label' => 'Make']);
    $count = FieldDefinition::count();
    $this->seed(CatalogueSeeder::class);

    expect(FieldDefinition::where('key', 'state_code')->count())->toBe(2)
        ->and(FieldDefinition::where('key', 'brand')->pluck('label')->all())->toBe(['Make'])
        ->and(FieldDefinition::count())->toBe($count + 2);
});

it('names no industry in application code', function () {
    $offenders = [];
    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        foreach (Industry::pluck('key') as $key) {
            if ($key !== 'custom' && preg_match("/['\"]{$key}['\"]/", $file->getContents())) {
                $offenders[] = $file->getRelativePathname().": $key";
            }
        }
    }
    expect($offenders)->toBe([]);
});
