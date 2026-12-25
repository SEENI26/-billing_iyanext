<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Catalog\Models\Product;
use App\Modules\Parties\PartyService;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->start = function (string $industry) {
        $this->owner = registerBusiness($industry);
        $this->tenant = Tenant::find($this->owner->tenant_id);
        $this->switchTo($this->owner);
    };
    $this->add = fn (array $values) => $this->postJson('/api/v1/products', $values + ['name' => 'Thing', 'unit' => 'Nos', 'selling_price' => '10']);
    $this->names = fn (string $url) => array_column(array_column($this->getJson("/api/v1/$url")->assertOk()->json('data'), 'values'), 'name');
});

it('keeps each industry\'s own fields, and drops another industry\'s', function (string $industry, array $own, array $foreign) {
    ($this->start)($industry);
    $id = ($this->add)($own + $foreign)->assertCreated()->json('data.id');
    $values = $this->getJson("/api/v1/products/$id")->assertOk()->json('data.values');
    expect($values)->toMatchArray($own);
    foreach (array_keys($foreign) as $key) {
        expect($values)->not->toHaveKey($key);
    }
})->with([
    'solar' => ['solar', ['wattage' => '540', 'warranty_months' => 300], ['flavour' => 'Mango']],
    'bike spares' => ['bike_spares', ['vehicle_model' => 'Splendor Plus', 'part_number' => 'HB-22'], ['wattage' => '5']],
    'ice cream' => ['ice_cream', ['flavour' => 'Mango', 'serving_type' => 'cone'], ['part_number' => 'X']],
    'stationery' => ['stationery', ['pieces_per_pack' => 12, 'wholesale_price' => '8.5'], ['flavour' => 'Mango']],
    'grocery' => ['grocery', ['sold_by_weight' => true, 'net_weight' => '500'], ['vehicle_model' => 'X']],
]);

it('keeps "no GST rate" and "0%" apart, and prices exactly as typed', function () {
    ($this->start)('grocery');
    ($this->add)([])->assertJsonPath('data.values.gst_rate', null);
    ($this->add)(['gst_rate' => 0])->assertJsonPath('data.values.gst_rate', '0.00');
    ($this->add)(['selling_price' => '19.9999'])->assertJsonPath('data.values.selling_price', '19.9999');
});

it('refuses numbers the columns cannot hold exactly', function (array $values, string $field) {
    ($this->start)('grocery');
    ($this->add)($values)->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    [['selling_price' => '1.23456'], 'selling_price'], [['selling_price' => '99999999999'], 'selling_price'], [['selling_price' => '-1'], 'selling_price'],
    [['min_stock' => '1.2345'], 'min_stock'], [['gst_rate' => '18.255'], 'gst_rate'], [['hsn_sac' => '12'], 'hsn_sac'],
    [['min_stock' => '10', 'max_stock' => '5'], 'max_stock'], [['subcategory' => 'Gel'], 'subcategory'], [['code' => str_repeat('9', 61)], 'code'], [['unit' => ''], 'unit'],
]);

it('keeps the purchase price when someone who cannot see it saves the form', function () {
    ($this->start)('grocery');
    $id = ($this->add)(['purchase_price' => '7.5'])->assertJsonPath('data.values.purchase_price', '7.5000')->json('data.id');

    $this->switchTo(staffMember($this->owner, ['products.view', 'products.edit', 'users.see_activity', 'stock.view']));
    $replies = [
        $this->putJson("/api/v1/products/$id", ['name' => 'Renamed', 'unit' => 'Nos', 'selling_price' => '11', 'purchase_price' => null])->assertOk(),
        $this->getJson("/api/v1/products/$id"), $this->getJson('/api/v1/products'), $this->getJson('/api/v1/products/search?q=renamed'), $this->getJson('/api/v1/activity'),
    ];
    foreach ($replies as $reply) {
        expect($reply->assertOk()->getContent())->not->toContain('purchase_price')->not->toContain('7.5');
    }
    expect(asTenant($this->tenant, fn () => Product::find($id)->purchase_price))->toBe('7.5000');
});

it('keeps values of a module that is switched off and on again', function () {
    ($this->start)('medical');
    $id = ($this->add)(['name' => 'Dolo', 'composition' => 'Paracetamol 650'])->json('data.id');
    $this->putJson('/api/v1/settings/modules/medicine', ['enabled' => false])->assertNoContent();
    expect($this->putJson("/api/v1/products/$id", ['name' => 'Dolo 650', 'unit' => 'Nos', 'selling_price' => '30'])->assertOk()->json('data.values'))->not->toHaveKey('composition');
    $this->putJson('/api/v1/settings/modules/medicine', ['enabled' => true])->assertNoContent();
    $this->getJson("/api/v1/products/$id")->assertJsonPath('data.values.composition', 'Paracetamol 650')->assertJsonPath('data.values.name', 'Dolo 650');
});

it('allows a product code once and a barcode many times', function () {
    ($this->start)('grocery');
    ($this->add)(['code' => 'A1', 'barcode' => '8901', 'name' => 'Oil old', 'mrp' => '100'])->assertCreated();
    ($this->add)(['code' => 'a1'])->assertStatus(422)->assertJsonValidationErrors('code');
    $second = ($this->add)(['code' => 'A2', 'barcode' => '8901', 'name' => 'Oil new', 'mrp' => '120'])->assertCreated()->json('data.id');
    expect(($this->names)('products/search?q=8901'))->toBe(['Oil new', 'Oil old']);
    $this->putJson("/api/v1/products/$second", ['name' => 'Oil new', 'unit' => 'Nos', 'selling_price' => '1', 'code' => 'A2'])->assertOk();
});

it('puts an exact barcode first, then names that start with the text', function () {
    ($this->start)('bike_spares');
    ($this->add)(['name' => 'Front brake 555']);
    ($this->add)(['name' => 'Brake shoe', 'part_number' => 'BS-77', 'vehicle_model' => 'Pulsar 150']);
    ($this->add)(['name' => 'Zip tie', 'barcode' => '555']);
    ($this->add)(['name' => 'செயின் கிட்']);
    expect(($this->names)('products/search?q=555'))->toBe(['Zip tie', 'Front brake 555'])
        ->and(($this->names)('products/search?q=brake'))->toBe(['Brake shoe', 'Front brake 555'])
        ->and(($this->names)('products/search?q=bs-77'))->toBe(['Brake shoe'])
        ->and(($this->names)('products/search?q='.urlencode('pulsar shoe')))->toBe(['Brake shoe'])
        ->and(($this->names)('products/search?q='.urlencode('செயின்')))->toBe(['செயின் கிட்'])
        ->and(($this->names)('products?q=pulsar'))->toBe(['Brake shoe'])
        ->and(($this->names)('products/search?q='))->toBe([]);
});

it('leaves stopped products out of search and the list', function () {
    ($this->start)('grocery');
    $id = ($this->add)(['name' => 'Old soap'])->json('data.id');
    $this->patchJson("/api/v1/products/$id/active", ['is_active' => false])->assertOk();
    expect(($this->names)('products/search?q=soap'))->toBe([])->and(($this->names)('products'))->toBe([])->and(($this->names)('products?active=0'))->toBe(['Old soap']);
});

it('keeps a product picture private, and removes it with the product', function () {
    Storage::fake('local');
    ($this->start)('grocery');
    $id = ($this->add)([])->assertJsonPath('data.has_image', false)->json('data.id');
    $this->postJson("/api/v1/products/$id/image", ['image' => UploadedFile::fake()->createWithContent('x.png', 'not a picture')])->assertStatus(422)->assertJsonValidationErrors('image');
    $this->postJson("/api/v1/products/$id/image", ['image' => UploadedFile::fake()->image('a.jpg', 2000, 1000)])->assertNoContent();
    $files = Storage::disk('local')->allFiles("tenants/{$this->tenant->id}/products");
    expect($files)->toHaveCount(1)->and(getimagesizefromstring(Storage::disk('local')->get($files[0])))->toMatchArray([0 => 800, 1 => 400, 'mime' => 'image/png']);
    $this->get("/api/v1/products/$id/image")->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->getJson("/api/v1/products/$id")->assertJsonPath('data.has_image', true);
    $this->deleteJson("/api/v1/products/$id")->assertNoContent();
    expect(Storage::disk('local')->allFiles("tenants/{$this->tenant->id}/products"))->toBe([]);
    $this->getJson("/api/v1/products/$id")->assertNotFound();
});

it('links suppliers, shown only to people who may see suppliers', function () {
    ($this->start)('grocery');
    $id = ($this->add)([])->json('data.id');
    $supplier = asTenant($this->tenant, fn () => app(PartyService::class)->save('supplier', null, ['name' => 'Sri Traders'], $this->owner))->id;
    $this->putJson("/api/v1/products/$id/suppliers", ['suppliers' => [['supplier_id' => $supplier, 'supplier_code' => 'ST-1']]])->assertOk()
        ->assertJsonPath('data.suppliers', [['supplier_id' => $supplier, 'name' => 'Sri Traders', 'supplier_code' => 'ST-1']]);
    $this->deleteJson("/api/v1/suppliers/$supplier")->assertStatus(409)->assertJsonPath('code', 'in_use');
    $this->switchTo(staffMember($this->owner, 'cashier'));
    expect($this->getJson("/api/v1/products/$id")->assertOk()->json('data'))->not->toHaveKey('suppliers');
});

it('refuses another business\'s supplier, category or brand', function () {
    ($this->start)('grocery');
    $other = asTenant($this->tenant, fn () => app(PartyService::class)->save('supplier', null, ['name' => 'Theirs'], $this->owner))->id;
    ($this->add)(['category' => 'Oils', 'brand' => 'Gold']);
    $lists = $this->getJson('/api/v1/product-lists')->json('data');

    ($this->start)('grocery');
    $id = ($this->add)(['category' => 'Mine'])->json('data.id');
    $this->putJson("/api/v1/products/$id/suppliers", ['suppliers' => [['supplier_id' => $other]]])->assertStatus(422);
    $this->patchJson("/api/v1/product-lists/categories/{$lists['categories'][0]['id']}", ['name' => 'Taken'])->assertNotFound();
    $this->deleteJson("/api/v1/product-lists/brands/{$lists['brands'][0]['id']}")->assertNotFound();
    expect(($this->names)("products?category={$lists['categories'][0]['id']}"))->toBe([]);
});

it('writes what changed to the activity log, by the field\'s name', function () {
    ($this->start)('grocery');
    $id = ($this->add)(['name' => 'Oil', 'brand' => 'Gold'])->json('data.id');
    $this->putJson("/api/v1/products/$id", ['name' => 'Oil', 'unit' => 'Nos', 'selling_price' => '12', 'brand' => 'Silver']);
    $entry = asTenant($this->tenant, fn () => AuditLog::where('action', 'product.updated')->sole());
    expect($entry->before)->toBe(['brand' => 'Gold', 'selling_price' => '10.0000'])->and($entry->after)->toBe(['brand' => 'Silver', 'selling_price' => '12.0000']);
});

it('follows the permissions for products', function () {
    ($this->start)('grocery');
    $id = ($this->add)([])->json('data.id');
    $this->switchTo(staffMember($this->owner, 'cashier'));
    $this->getJson("/api/v1/products/$id")->assertOk();
    ($this->add)([])->assertForbidden();
    $this->putJson("/api/v1/products/$id", [])->assertForbidden();
    $this->patchJson("/api/v1/products/$id/active", ['is_active' => false])->assertForbidden();
    $this->deleteJson("/api/v1/products/$id/image")->assertForbidden();
    $this->deleteJson("/api/v1/products/$id")->assertForbidden();
});
