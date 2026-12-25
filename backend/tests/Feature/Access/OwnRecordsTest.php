<?php

use App\Modules\Access\Models\Role;
use App\Modules\Access\RoleTemplates;
use App\Modules\IndustryConfig\Catalogue;
use Database\Seeders\CatalogueSeeder;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('grocery');
    $this->tenant = tenantOf($this->owner);
    $this->seller = staffMember($this->owner, ['customers.view', 'customers.create', 'customers.edit', 'customers.delete', 'users.view', 'users.create', 'users.edit', 'users.delete', 'roles.manage']);
    $this->access = fn (string $to) => asTenant($this->tenant, fn () => $this->seller->roles()->first()->update(['data_access' => $to]));
    $this->as = fn ($person) => $this->flushSession()->actingAs($person->fresh(), 'web');
});

it('shows a person only the customers they added, when their role says so', function () {
    ($this->access)('own');
    ($this->as)($this->owner);
    $theirs = $this->postJson('/api/v1/customers', ['name' => 'Of the owner'])->assertCreated()->json('data.id');

    ($this->as)($this->seller);
    $own = $this->postJson('/api/v1/customers', ['name' => 'Of the seller'])->assertCreated()->json('data.id');
    $this->getJson('/api/v1/customers')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own);
    $this->getJson("/api/v1/customers/$own")->assertOk();
    $this->getJson("/api/v1/customers/$theirs")->assertNotFound();
    $this->putJson("/api/v1/customers/$theirs", ['name' => 'Taken'])->assertNotFound();
    $this->patchJson("/api/v1/customers/$theirs/active", ['is_active' => false])->assertNotFound();
    $this->deleteJson("/api/v1/customers/$theirs")->assertNotFound();

    ($this->access)('all');
    ($this->as)($this->seller)->getJson('/api/v1/customers')->assertJsonCount(2, 'data');
    ($this->as)($this->owner)->getJson('/api/v1/customers')->assertJsonCount(2, 'data');
});

it('does not let someone kept to their own records give a role that sees everyone\'s', function () {
    ($this->access)('own');
    $role = ['name' => 'Wide', 'permissions' => ['customers.view']];
    ($this->as)($this->seller)->postJson('/api/v1/roles', $role + ['data_access' => 'all'])->assertForbidden();
    $this->postJson('/api/v1/roles', $role)->assertForbidden();
    $this->postJson('/api/v1/roles', $role + ['data_access' => 'own'])->assertCreated()->assertJsonPath('data.data_access', 'own');
    $mine = asTenant($this->tenant, fn () => $this->seller->roles()->value('roles.id'));
    $this->putJson("/api/v1/roles/$mine", $role + ['data_access' => 'all'])->assertForbidden();

    $wide = ($this->as)($this->owner)->postJson('/api/v1/roles', $role)->assertCreated()->assertJsonPath('data.data_access', 'all')->json('data.id');
    ($this->as)($this->seller)->postJson('/api/v1/staff', ['name' => 'Friend', 'mobile' => '9876500000', 'password' => 'Secret123', 'role_id' => $wide])->assertForbidden();
});

it('does not let someone kept to their own records narrow a role that sees everyone\'s', function () {
    ($this->access)('own');
    $wide = ($this->as)($this->owner)->postJson('/api/v1/roles', ['name' => 'Wide', 'permissions' => ['customers.view']])->assertCreated()->json('data.id');

    ($this->as)($this->seller)->putJson("/api/v1/roles/$wide", ['name' => 'Wide', 'permissions' => ['customers.view'], 'data_access' => 'own'])->assertForbidden();

    expect(asTenant($this->tenant, fn () => Role::find($wide)->data_access))->toBe('all');
});

it('does not let someone kept to their own records delete a role that sees everyone\'s', function () {
    ($this->access)('own');
    ($this->as)($this->owner);
    [$wide, $narrow] = array_map(fn (string $access) => $this->postJson('/api/v1/roles', ['name' => $access, 'permissions' => ['customers.view'], 'data_access' => $access])->assertCreated()->json('data.id'), ['all', 'own']);

    ($this->as)($this->seller)->deleteJson("/api/v1/roles/$wide")->assertForbidden();
    $this->deleteJson("/api/v1/roles/$narrow")->assertNoContent();

    expect(asTenant($this->tenant, fn () => Role::whereKey([$wide, $narrow])->pluck('id')->all()))->toBe([$wide]);
});

it('names only permissions that exist in the starting roles', function () {
    $keys = app(Catalogue::class)->permissionKeys();
    foreach (RoleTemplates::ALL as $role => [, , $permissions]) {
        foreach ($permissions as $pattern) {
            $found = $pattern === '*' || array_filter($keys, fn ($key) => $key === $pattern || (str_ends_with($pattern, '.*') && str_starts_with($key, substr($pattern, 0, -1))));
            expect((bool) $found)->toBeTrue("$role: $pattern");
        }
    }
    expect(asTenant($this->tenant, fn () => Role::where('data_access', 'own')->count()))->toBe(0);
});
