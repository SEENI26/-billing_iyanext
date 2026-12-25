<?php

use App\Modules\Catalog\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('stationery');
    $this->tenant = Tenant::find($this->owner->tenant_id);
    $this->actingAs($this->owner);
    $this->add = fn (array $values) => $this->postJson('/api/v1/products', $values + ['name' => 'Pen', 'unit' => 'Nos', 'selling_price' => '10']);
    $this->lists = fn () => $this->getJson('/api/v1/product-lists')->assertOk()->json('data');
});

it('treats one name written three ways as one category', function () {
    ($this->add)(['category' => 'pens']);
    ($this->add)(['category' => ' Pens ', 'subcategory' => 'Gel']);
    ($this->add)(['category' => 'PENS', 'subcategory' => 'gel']);
    ($this->add)(['category' => 'Books', 'subcategory' => 'Gel']);
    $categories = ($this->lists)()['categories'];
    expect(array_column($categories, 'name'))->toEqualCanonicalizing(['pens', 'Books', 'Gel', 'Gel']);
    $pens = collect($categories)->firstWhere('name', 'pens');
    expect($this->getJson("/api/v1/products?category={$pens['id']}")->json('meta.total'))->toBe(3);
});

it('clears the subcategory when the category changes', function () {
    $id = ($this->add)(['category' => 'Pens', 'subcategory' => 'Gel'])->json('data.id');
    $base = ['name' => 'Pen', 'unit' => 'Nos', 'selling_price' => '10'];
    $this->putJson("/api/v1/products/$id", $base + ['category' => 'Books'])->assertJsonPath('data.values.subcategory', null);
    $this->putJson("/api/v1/products/$id", $base + ['subcategory' => 'Ruled'])->assertJsonPath('data.values.category', 'Books')->assertJsonPath('data.values.subcategory', 'Ruled');
});

it('offers common units with their GST codes, and adds one only when it is used', function () {
    expect(($this->lists)()['units'])->toBe([])->and(($this->lists)()['common_units'])->toContain('Nos', 'Kg', 'Dozen');
    ($this->add)(['unit' => 'kg']);
    ($this->add)(['unit' => 'Bundle']);
    expect(array_map(fn ($u) => [$u['name'], $u['gst_code']], ($this->lists)()['units']))->toBe([['Bundle', null], ['Kg', 'KGS']]);
});

it('renames a brand everywhere, in search too', function () {
    $id = ($this->add)(['brand' => 'Celo'])->json('data.id');
    ($this->add)(['brand' => 'Reynolds']);
    $brand = collect(($this->lists)()['brands'])->firstWhere('name', 'Celo')['id'];
    $this->patchJson("/api/v1/product-lists/brands/$brand", ['name' => 'reynolds'])->assertStatus(422)->assertJsonValidationErrors('name');
    $this->patchJson("/api/v1/product-lists/brands/$brand", ['name' => 'Cello'])->assertOk();
    $this->getJson("/api/v1/products/$id")->assertJsonPath('data.values.brand', 'Cello');
    expect($this->getJson('/api/v1/products?q=cello')->json('meta.total'))->toBe(1)->and($this->getJson('/api/v1/products?q=celo')->json('meta.total'))->toBe(0);
});

it('deletes a brand only when no product uses it', function () {
    $id = ($this->add)(['brand' => 'Celo'])->json('data.id');
    $brand = ($this->lists)()['brands'][0]['id'];
    $this->deleteJson("/api/v1/product-lists/brands/$brand")->assertStatus(409)->assertJsonPath('code', 'in_use');
    $this->putJson("/api/v1/products/$id", ['name' => 'Pen', 'unit' => 'Nos', 'selling_price' => '10', 'brand' => null]);
    $this->deleteJson("/api/v1/product-lists/brands/$brand")->assertNoContent();
    $this->deleteJson('/api/v1/product-lists/planets/1')->assertNotFound();
});

it('rebuilds what search looks through for every business', function () {
    ($this->add)(['name' => 'Notebook']);
    asTenant($this->tenant, fn () => Product::query()->update(['search_text' => 'wrong']));
    $this->artisan('search:rebuild')->assertSuccessful();
    expect($this->getJson('/api/v1/products?q=notebook')->json('meta.total'))->toBe(1);
});
