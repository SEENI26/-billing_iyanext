<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\IndustryConfig\AttributeValidator;
use App\Modules\IndustryConfig\Models\FieldDefinition;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('medical');
    $this->tenant = Tenant::find($this->owner->tenant_id);
    $this->actingAs($this->owner);
    $this->config = fn () => $this->getJson('/api/v1/tenant/config')->assertOk()->json('data');
    $this->fieldKeys = fn () => array_column(($this->config)()['fields']['product'], 'key');
});

it('refuses to turn off a module another one needs, and names it', function () {
    $this->putJson('/api/v1/settings/modules/batch_expiry', ['enabled' => false])->assertUnprocessable()->assertJsonPath('code', 'module_in_use')->assertSee('Medicine Details');
    $this->putJson('/api/v1/settings/modules/medicine', ['enabled' => false])->assertNoContent();
    $this->putJson('/api/v1/settings/modules/batch_expiry', ['enabled' => false])->assertNoContent();
    expect(($this->config)()['modules'])->not->toContain('batch_expiry', 'medicine');
});

it('turns on what a module needs along with it', function () {
    foreach (['medicine', 'batch_expiry'] as $module) {
        $this->putJson("/api/v1/settings/modules/$module", ['enabled' => false])->assertNoContent();
    }
    $this->putJson('/api/v1/settings/modules/medicine', ['enabled' => true])->assertNoContent();
    expect(($this->config)()['modules'])->toContain('batch_expiry', 'medicine');
});

it('does not offer an unrelated or core module', function () {
    $this->putJson('/api/v1/settings/modules/flavours', ['enabled' => true])->assertNotFound();
    $this->putJson('/api/v1/settings/modules/sales', ['enabled' => false])->assertUnprocessable()->assertJsonPath('code', 'module_is_core');
    expect(array_column($this->getJson('/api/v1/settings/modules')->json('data'), 'key'))->not->toContain('flavours', 'vehicle_fit');
});

it('hides, renames and protects fields', function () {
    $id = fn (string $key) => FieldDefinition::where(['entity' => 'product', 'key' => $key])->value('id');
    $this->patchJson('/api/v1/settings/fields/'.$id('subcategory'), ['is_hidden' => true])->assertNoContent();
    $this->patchJson('/api/v1/settings/fields/'.$id('brand'), ['label' => 'Company'])->assertNoContent();
    expect(($this->fieldKeys)())->not->toContain('subcategory');
    expect(collect(($this->config)()['fields']['product'])->firstWhere('key', 'brand')['label'])->toBe('Company');

    $this->patchJson('/api/v1/settings/fields/'.$id('name'), ['is_hidden' => true])->assertUnprocessable()->assertJsonPath('code', 'field_is_locked');
    $this->patchJson('/api/v1/settings/fields/'.$id('flavour'), ['is_hidden' => true])->assertNotFound();
});

it('adds the business\'s own field and validates against it', function () {
    $field = $this->postJson('/api/v1/settings/custom-fields', ['entity' => 'product', 'label' => 'Rack', 'type' => 'select', 'options' => ['A1', 'B2'], 'is_required' => true])->assertCreated()->json('data');
    expect(($this->fieldKeys)())->toContain($field['key']);

    $check = fn (array $values) => asTenant($this->tenant->fresh(), fn () => app(AttributeValidator::class)->validate('product', $values + ['name' => 'Dolo', 'unit' => 'strip', 'selling_price' => '30.50']));
    expect($check([$field['key'] => 'A1', 'unknown' => 'x']))->toHaveKey($field['key'])->not->toHaveKey('unknown');
    expect(fn () => $check([]))->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey($field['key']));
    expect(fn () => $check([$field['key'] => 'C9']))->toThrow(ValidationException::class);
    expect(fn () => $check([$field['key'] => 'A1', 'gst_rate' => 101]))->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('gst_rate'));

    $this->patchJson("/api/v1/settings/custom-fields/{$field['id']}", ['is_hidden' => true])->assertOk();
    expect(($this->fieldKeys)())->not->toContain($field['key']);
});

it('saves invoice choices and refuses columns the business does not have', function () {
    $this->putJson('/api/v1/settings/invoice', ['columns' => ['quotation' => ['product', 'rate']], 'terms' => 'No returns'])->assertOk()->assertJsonPath('data.terms', 'No returns');
    $config = ($this->config)();
    expect(array_column($config['document_columns']['quotation'], 'key'))->toBe(['product', 'rate']);
    expect(array_column($config['document_columns']['tax_invoice'], 'key'))->toContain('batch', 'expiry');
    $this->putJson('/api/v1/settings/invoice', ['columns' => ['quotation' => ['flavour']]])->assertUnprocessable();
});

it('checks a new state against the GSTIN already on file', function () {
    $this->patchJson('/api/v1/settings/business', ['state_id' => State::where('gst_code', '29')->value('id')])->assertUnprocessable()->assertJsonValidationErrors('gstin');
    $this->patchJson('/api/v1/settings/business', ['business_name' => 'New Name'])->assertOk()->assertJsonPath('data.business_name', 'New Name');
    asTenant($this->tenant, fn () => expect(AuditLog::where('action', 'settings.business_updated')->sole()->after)->toBe(['business_name' => 'New Name']));
});

it('re-draws a logo, refuses a disguised file, and keeps it private', function () {
    Storage::fake('local');
    $this->postJson('/api/v1/settings/images/logo', ['image' => UploadedFile::fake()->image('logo.jpg', 1600, 400)])->assertNoContent();
    $path = $this->tenant->fresh()->logo_path;
    expect($path)->toStartWith("tenants/{$this->tenant->id}/")->and(getimagesizefromstring(Storage::disk('local')->get($path)))->toMatchArray([0 => 800, 1 => 200, 'mime' => 'image/png']);
    $this->get('/api/v1/settings/images/logo')->assertOk()->assertHeader('Content-Type', 'image/png');

    $this->postJson('/api/v1/settings/images/logo', ['image' => UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;')])->assertUnprocessable();

    $this->flushSession(); // another browser
    $this->actingAs(registerBusiness('solar'));
    $this->get('/api/v1/settings/images/logo')->assertNotFound();
});
