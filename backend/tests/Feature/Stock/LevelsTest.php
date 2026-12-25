<?php

use App\Modules\Stock\Models\StockMovement;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('grocery');
    $this->tenant = Tenant::find($this->owner->tenant_id);
    $this->actingAs($this->owner);
    $this->add = fn (array $values) => $this->postJson('/api/v1/products', $values + ['name' => 'Rice', 'unit' => 'Kg', 'selling_price' => '60'])->assertCreated()->json('data.id');
    $this->base = ['name' => 'Rice', 'unit' => 'Kg', 'selling_price' => '60'];
    $this->stock = fn (string $query = '') => $this->getJson("/api/v1/stock$query")->assertOk()->json();
});

it('puts opening stock in once, at the purchase price', function () {
    $id = ($this->add)(['opening_stock' => '12.5', 'purchase_price' => '40']);
    $this->getJson("/api/v1/products/$id")->assertJsonPath('data.stock', ['quantity' => '12.500', 'status' => 'ok', 'average_cost' => '40.000000', 'value' => '500.00']);
    $this->putJson("/api/v1/products/$id", $this->base + ['opening_stock' => '99'])->assertOk()->assertJsonPath('data.stock.quantity', '12.500');
    $moves = $this->getJson("/api/v1/stock/$id/movements")->assertOk()->json('data');
    expect($moves)->toHaveCount(1)->and($moves[0])->toMatchArray(['kind' => 'opening', 'quantity' => '12.500', 'balance_after' => '12.500', 'user' => 'Kavitha', 'unit_cost' => '40.000000']);
    $this->artisan('stock:check')->assertSuccessful();
});

it('says what is low, out and over', function () {
    ($this->add)(['name' => 'At minimum', 'opening_stock' => '5', 'min_stock' => '5']);
    ($this->add)(['name' => 'Below', 'opening_stock' => '2', 'min_stock' => '5']);
    ($this->add)(['name' => 'Fine', 'opening_stock' => '6', 'min_stock' => '5', 'max_stock' => '6']);
    ($this->add)(['name' => 'Nothing left']);
    ($this->add)(['name' => 'Too many', 'opening_stock' => '7', 'max_stock' => '6']);
    ($this->add)(['name' => 'Delivery', 'is_service' => true, 'opening_stock' => '3']);
    $this->patchJson('/api/v1/products/'.($this->add)(['name' => 'Stopped']).'/active', ['is_active' => false]);

    $status = fn (string $q = '') => array_column(($this->stock)($q)['data'], 'status', 'name');
    expect($status())->toBe(['At minimum' => 'low', 'Below' => 'low', 'Fine' => 'ok', 'Nothing left' => 'out', 'Too many' => 'over'])
        ->and(array_keys($status('?status=low')))->toBe(['At minimum', 'Below', 'Nothing left'])
        ->and(array_keys($status('?status=out')))->toBe(['Nothing left'])
        ->and(array_keys($status('?status=over')))->toBe(['Too many'])
        ->and(array_keys($status('?q=nothing')))->toBe(['Nothing left']);
    expect($this->getJson('/api/v1/products?q=delivery')->json('data.0.stock.status'))->toBe('service');
});

it('adds up what the stock is worth, for those who may see it', function () {
    ($this->add)(['opening_stock' => '12.5', 'purchase_price' => '40']);
    ($this->add)(['name' => 'Dal', 'opening_stock' => '3', 'purchase_price' => '33.33']);
    expect(($this->stock)()['meta']['total_value'])->toBe('599.99');

    $this->switchTo(staffMember($this->owner, 'salesperson'));
    $reply = $this->getJson('/api/v1/stock')->assertOk();
    foreach ([$reply, $this->getJson('/api/v1/products'), $this->getJson('/api/v1/stock/'.$reply->json('data.0.id').'/movements')] as $r) {
        expect($r->assertOk()->getContent())->toContain('quantity')->not->toContain('cost')->not->toContain('value"')->not->toContain('33.33');
    }
    $this->switchTo(staffMember($this->owner, 'cashier'));
    $this->getJson('/api/v1/stock')->assertForbidden();
    expect($this->getJson('/api/v1/products')->json('data.0'))->not->toHaveKey('stock');
});

it('keeps a product that has moved, but lets it be stopped', function () {
    $id = ($this->add)(['opening_stock' => '1']);
    $this->getJson("/api/v1/products/$id")->assertJsonPath('data.has_history', true);
    $this->getJson('/api/v1/products/'.($this->add)(['name' => 'New']))->assertJsonPath('data.has_history', false);
    $this->deleteJson("/api/v1/products/$id")->assertStatus(409)->assertJsonPath('code', 'in_use');
    $this->patchJson("/api/v1/products/$id/active", ['is_active' => false])->assertOk();
    $this->getJson("/api/v1/products/$id")->assertJsonPath('data.stock.quantity', '1.000');
});

it('will not turn a product with stock into a service', function () {
    $id = ($this->add)(['opening_stock' => '1']);
    $this->putJson("/api/v1/products/$id", $this->base + ['is_service' => true])->assertStatus(422)->assertJsonValidationErrors('is_service');
    $empty = ($this->add)(['name' => 'Fitting']);
    $this->putJson("/api/v1/products/$empty", $this->base + ['is_service' => true])->assertOk();
    expect(asTenant($this->tenant, fn () => StockMovement::count()))->toBe(1);
});
