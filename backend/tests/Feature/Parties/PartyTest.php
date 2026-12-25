<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\IndustryConfig\Models\TenantCustomField;
use App\Modules\Parties\Models\Customer;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Database\QueryException;

const GOOD_GSTIN = '33AAPFU0939F1Z2';

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('stationery');
    $this->tenant = Tenant::find($this->owner->tenant_id);
    $this->actingAs($this->owner);
    $this->add = fn (array $values, string $kind = 'customers') => $this->postJson("/api/v1/$kind", $values);
});

it('keeps a customer with the industry\'s own fields and the owner\'s', function () {
    $key = asTenant($this->tenant, fn () => TenantCustomField::create(['entity' => 'customer', 'key' => 'custom_school', 'type' => 'text', 'label' => 'School', 'label_ta' => 'பள்ளி']))->key;
    $this->tenant->increment('config_version');

    $id = ($this->add)(['name' => 'Kavitha', 'price_tier' => 'wholesale', $key => 'St. Mary\'s', 'flavour' => 'not ours'])->assertCreated()->json('data.id');
    $values = $this->getJson("/api/v1/customers/$id")->assertOk()->assertJsonPath('data.is_active', true)->json('data.values');
    expect($values)->toMatchArray(['name' => 'Kavitha', 'price_tier' => 'wholesale', $key => 'St. Mary\'s', 'mobile' => null])->not->toHaveKey('flavour')->not->toHaveKey('credit_limit');
});

it('leaves out of a change what was not sent, and clears what was sent blank', function () {
    $id = ($this->add)(['name' => 'Kavitha', 'price_tier' => 'wholesale', 'mobile' => '9876543210'])->json('data.id');
    $this->putJson("/api/v1/customers/$id", ['name' => 'Kavitha S', 'mobile' => ''])->assertOk()
        ->assertJsonPath('data.values.price_tier', 'wholesale')->assertJsonPath('data.values.mobile', null)->assertJsonPath('data.values.name', 'Kavitha S');
});

it('stores mobile numbers one way and refuses a wrong one', function () {
    ($this->add)(['name' => 'A', 'mobile' => '+91 98765 43210'])->assertCreated()->assertJsonPath('data.values.mobile', '9876543210');
    ($this->add)(['name' => 'A', 'mobile' => '12345'])->assertStatus(422)->assertJsonValidationErrors('mobile');
    ($this->add)(['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
    ($this->add)(['name' => str_repeat('a', 201)])->assertStatus(422)->assertJsonValidationErrors('name');
});

it('checks a GSTIN and takes the state from it', function () {
    $id = ($this->add)(['name' => 'A', 'gstin' => '33aapfu0939f1z2 '])->assertCreated()->assertJsonPath('data.values.state_code', '33')->assertJsonPath('data.values.gstin', GOOD_GSTIN)->json('data.id');
    ($this->add)(['name' => 'A', 'gstin' => GOOD_GSTIN, 'state_code' => '29'])->assertStatus(422)->assertJsonValidationErrors('state_code');
    ($this->add)(['name' => 'A', 'gstin' => '33AAPFU0939F1Z3'])->assertStatus(422)->assertJsonValidationErrors('gstin');
    // Changing only the state must still agree with the number already kept.
    $this->putJson("/api/v1/customers/$id", ['name' => 'A', 'state_code' => '29'])->assertStatus(422)->assertJsonValidationErrors('state_code');
});

it('finds people by every word typed, taken as plain text', function () {
    ($this->add)(['name' => 'Kavitha', 'mobile' => '9876543210']);
    ($this->add)(['name' => 'Kavin', 'mobile' => '9123456789']);
    ($this->add)(['name' => 'முருகன்']);
    ($this->add)(['name' => '100% Cotton_Shop']);
    $find = fn (string $q) => array_column(array_column($this->getJson('/api/v1/customers?q='.urlencode($q))->assertOk()->json('data'), 'values'), 'name');
    expect($find('kav 98'))->toBe(['Kavitha'])->and($find('KAV'))->toBe(['Kavin', 'Kavitha'])->and($find('முரு'))->toBe(['முருகன்'])
        ->and($find('100%'))->toBe(['100% Cotton_Shop'])->and($find('n_s'))->toBe(['100% Cotton_Shop'])->and($find('v_t'))->toBe([]);
});

it('leaves out switched-off customers unless asked for them', function () {
    $id = ($this->add)(['name' => 'Old'])->json('data.id');
    ($this->add)(['name' => 'Current']);
    $this->patchJson("/api/v1/customers/$id/active", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    expect($this->getJson('/api/v1/customers')->json('meta'))->toBe(['page' => 1, 'pages' => 1, 'total' => 1]);
    expect($this->getJson('/api/v1/customers?active=0')->json('data.0.values.name'))->toBe('Old');
});

it('lets a cashier add a customer and nothing more', function () {
    $id = ($this->add)(['name' => 'Kavitha'])->json('data.id');
    $this->switchTo(staffMember($this->owner, 'cashier'));
    ($this->add)(['name' => 'New'])->assertCreated();
    $this->putJson("/api/v1/customers/$id", ['name' => 'X'])->assertForbidden();
    $this->patchJson("/api/v1/customers/$id/active", ['is_active' => false])->assertForbidden();
    $this->deleteJson("/api/v1/customers/$id")->assertForbidden();
    $this->getJson('/api/v1/suppliers')->assertForbidden();
    ($this->add)(['name' => 'X'], 'suppliers')->assertForbidden();
});

it('writes one activity entry for each thing done', function () {
    $id = ($this->add)(['name' => 'Kavitha', 'price_tier' => 'retail'])->json('data.id');
    $this->putJson("/api/v1/customers/$id", ['name' => 'Kavitha', 'price_tier' => 'wholesale']);
    $this->putJson("/api/v1/customers/$id", ['name' => 'Kavitha', 'price_tier' => 'wholesale']);
    $this->patchJson("/api/v1/customers/$id/active", ['is_active' => false]);
    $this->deleteJson("/api/v1/customers/$id")->assertNoContent();
    $log = asTenant($this->tenant, fn () => AuditLog::where('entity_type', 'customer')->orderBy('id')->get());
    expect($log->pluck('action')->all())->toBe(['customer.created', 'customer.updated', 'customer.switched_off', 'customer.deleted'])
        ->and($log[1]->before)->toBe(['price_tier' => 'retail'])->and($log[1]->after)->toBe(['price_tier' => 'wholesale'])
        ->and($log[3]->before)->toMatchArray(['name' => 'Kavitha']);
});

it('will not delete a customer something else refers to', function () {
    $id = ($this->add)(['name' => 'Kavitha'])->json('data.id');
    Customer::deleting(fn () => throw new QueryException('mysql', 'delete', [], tap(new PDOException('refused'), fn ($e) => $e->errorInfo = ['23000', 1451, 'refused'])));
    try {
        $this->deleteJson("/api/v1/customers/$id")->assertStatus(409)->assertJsonPath('code', 'in_use');
    } finally {
        Customer::flushEventListeners();
        Customer::clearBootedModels();
    }
    $this->getJson("/api/v1/customers/$id")->assertOk();
});

it('keeps suppliers the same way, with one address', function () {
    ($this->add)(['name' => 'Sri Papers', 'address' => '4 Mill Road', 'gstin' => GOOD_GSTIN], 'suppliers')->assertCreated()
        ->assertJsonPath('data.values.address', '4 Mill Road')->assertJsonPath('data.values.state_code', '33');
    expect($this->getJson('/api/v1/suppliers?q=papers')->json('meta.total'))->toBe(1);
});
